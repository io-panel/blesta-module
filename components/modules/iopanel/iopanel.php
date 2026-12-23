<?php

declare(strict_types=1);

/**
 * ioPanel v2.0.0 Provisioning Module for Blesta.
 *
 * Place this directory at: <BLESTA_ROOT>/components/modules/iopanel/
 *
 * @see https://iopanel.io
 */
class Iopanel extends Module
{
    /**
     * Initialize the module, loading configuration, language, and components.
     */
    public function __construct()
    {
        Language::loadLang('iopanel', null, dirname(__FILE__) . DS . 'language' . DS);
        $this->loadConfig(dirname(__FILE__) . DS . 'config.json');
        Loader::loadComponents($this, ['Input']);
    }

    /**
     * Return server group ordering options.
     *
     * @return array<string, string>
     */
    public function getGroupOrderOptions(): array
    {
        return [
            'roundrobin' => Language::_('Iopanel.order_options.roundrobin', true),
            'first' => Language::_('Iopanel.order_options.first', true),
        ];
    }

    /**
     * Select the best module row (server) from a server group.
     *
     * @param int $module_group_id
     * @return int
     */
    public function selectModuleRow($module_group_id)
    {
        if (!isset($this->ModuleManager)) {
            Loader::loadModels($this, ['ModuleManager']);
        }

        $group = $this->ModuleManager->getGroup($module_group_id);
        if (!$group || empty($group->rows)) {
            return 0;
        }

        $rows = $group->rows;
        $order = (string) ($group->add_order ?? 'roundrobin');

        if ($order === 'first') {
            foreach ($rows as $row) {
                $limit = (int) ($row->meta->account_limit ?? 0);
                $count = (int) ($row->meta->account_count ?? 0);
                if ($limit <= 0 || $count < $limit) {
                    return (int) $row->id;
                }
            }

            return (int) $rows[0]->id;
        }

        // Default: roundrobin (least-loaded non-full server)
        $bestRowId = (int) $rows[0]->id;
        $lowestCount = PHP_INT_MAX;

        foreach ($rows as $row) {
            $limit = (int) ($row->meta->account_limit ?? 0);
            $count = (int) ($row->meta->account_count ?? 0);
            if ($limit > 0 && $count >= $limit) {
                continue;
            }
            if ($count < $lowestCount) {
                $lowestCount = $count;
                $bestRowId = (int) $row->id;
            }
        }

        return $bestRowId;
    }

    // =========================================================================
    // Module Management (Servers & Server Groups)
    // =========================================================================

    /**
     * Render the module management view (list servers & groups).
     *
     * @param stdClass $module
     * @param array<string, mixed> $vars
     * @return string
     */
    public function manageModule($module, array &$vars): string
    {
        $this->view = new View('manage', 'default');
        $this->view->base_uri = $this->base_uri;
        $this->view->setDefaultView('components' . DS . 'modules' . DS . 'iopanel' . DS);

        Loader::loadHelpers($this, ['Form', 'Html', 'Widget']);

        $this->view->set('module', $module);

        return $this->view->fetch();
    }

    /**
     * Render the Add ioPanel Server form.
     *
     * @param array<string, mixed> $vars
     * @return string
     */
    public function manageAddRow(array &$vars): string
    {
        $this->view = new View('add_row', 'default');
        $this->view->base_uri = $this->base_uri;
        $this->view->setDefaultView('components' . DS . 'modules' . DS . 'iopanel' . DS);

        Loader::loadHelpers($this, ['Form', 'Html', 'Widget']);

        if (empty($vars)) {
            $vars = [
                'port' => '2083',
                'use_ssl' => 'true',
                'verify_ssl' => 'true',
                'name_servers' => ['', ''],
            ];
        }

        $this->view->set('vars', (object) $vars);

        return $this->view->fetch();
    }

    /**
     * Render the Edit ioPanel Server form.
     *
     * @param stdClass $module_row
     * @param array<string, mixed> $vars
     * @return string
     */
    public function manageEditRow($module_row, array &$vars): string
    {
        $this->view = new View('edit_row', 'default');
        $this->view->base_uri = $this->base_uri;
        $this->view->setDefaultView('components' . DS . 'modules' . DS . 'iopanel' . DS);

        Loader::loadHelpers($this, ['Form', 'Html', 'Widget']);

        if (empty($vars)) {
            $vars = (array) $module_row->meta;
            // Never echo stored secrets back into edit form inputs
            $vars['api_token'] = '';
            $vars['password'] = '';
        }

        if (empty($vars['name_servers']) || !is_array($vars['name_servers'])) {
            $vars['name_servers'] = ['', ''];
        }

        $this->view->set('vars', (object) $vars);
        $this->view->set('has_api_token', !empty($module_row->meta->api_token));
        $this->view->set('has_password', !empty($module_row->meta->password));

        return $this->view->fetch();
    }

    /**
     * Validate and add a new ioPanel server row.
     *
     * @param array<string, mixed> $vars
     * @return array<int, array<string, mixed>>|null
     */
    public function addModuleRow(array &$vars)
    {
        $metaFields = [
            'server_name',
            'host_name',
            'ip_address',
            'port',
            'use_ssl',
            'verify_ssl',
            'api_token',
            'user_name',
            'password',
            'account_limit',
            'account_count',
            'name_servers',
            'notes',
        ];
        $encryptedFields = ['api_token', 'password'];

        $vars['use_ssl'] = !empty($vars['use_ssl']) ? 'true' : 'false';
        $vars['verify_ssl'] = !empty($vars['verify_ssl']) ? 'true' : 'false';
        $vars['port'] = trim((string) ($vars['port'] ?? '')) !== '' ? trim((string) $vars['port']) : '2083';
        $vars['account_count'] = '0';

        // Clean empty trailing nameservers
        if (isset($vars['name_servers']) && is_array($vars['name_servers'])) {
            $vars['name_servers'] = array_values(array_filter(array_map('trim', $vars['name_servers']), static function (string $ns): bool {
                return $ns !== '';
            }));
        } else {
            $vars['name_servers'] = [];
        }

        $this->Input->setRules($this->getRowRules($vars));
        if (!$this->Input->validates($vars)) {
            return null;
        }

        // Verify live connectivity against ioPanel v2.0.0 and fetch initial account count
        try {
            $api = $this->createApiFromArray($vars);
            $profile = $api->getProfile();
            $this->logApiCall($api);

            if (empty($profile['profile']['username'])) {
                $this->Input->setErrors([
                    'api' => ['connection' => Language::_('Iopanel.!error.api_connection', true, 'Invalid profile response from ioPanel.')],
                ]);

                return null;
            }

            if (isset($profile['profile']['statistics']['total_users'])) {
                $vars['account_count'] = (string) ((int) $profile['profile']['statistics']['total_users']);
            }
        } catch (\Throwable $e) {
            if (isset($api)) {
                $this->logApiCall($api);
            }
            $this->Input->setErrors([
                'api' => ['connection' => Language::_('Iopanel.!error.api_connection', true, $e->getMessage())],
            ]);

            return null;
        }

        $meta = [];
        foreach ($metaFields as $key) {
            $meta[] = [
                'key' => $key,
                'value' => $vars[$key] ?? '',
                'encrypted' => in_array($key, $encryptedFields, true) ? 1 : 0,
            ];
        }

        return $meta;
    }

    /**
     * Validate and update an existing ioPanel server row.
     *
     * @param stdClass $module_row
     * @param array<string, mixed> $vars
     * @return array<int, array<string, mixed>>|null
     */
    public function editModuleRow($module_row, array &$vars)
    {
        $metaFields = [
            'server_name',
            'host_name',
            'ip_address',
            'port',
            'use_ssl',
            'verify_ssl',
            'api_token',
            'user_name',
            'password',
            'account_limit',
            'account_count',
            'name_servers',
            'notes',
        ];
        $encryptedFields = ['api_token', 'password'];

        $vars['use_ssl'] = !empty($vars['use_ssl']) ? 'true' : 'false';
        $vars['verify_ssl'] = !empty($vars['verify_ssl']) ? 'true' : 'false';
        $vars['port'] = trim((string) ($vars['port'] ?? '')) !== '' ? trim((string) $vars['port']) : '2083';
        $vars['account_count'] = (string) ($module_row->meta->account_count ?? '0');

        // Preserve existing encrypted credentials when left blank during edit
        if (trim((string) ($vars['api_token'] ?? '')) === '' && !empty($module_row->meta->api_token)) {
            $vars['api_token'] = (string) $module_row->meta->api_token;
        }
        if ((string) ($vars['password'] ?? '') === '' && !empty($module_row->meta->password)) {
            $vars['password'] = (string) $module_row->meta->password;
        }

        if (isset($vars['name_servers']) && is_array($vars['name_servers'])) {
            $vars['name_servers'] = array_values(array_filter(array_map('trim', $vars['name_servers']), static function (string $ns): bool {
                return $ns !== '';
            }));
        } else {
            $vars['name_servers'] = [];
        }

        $this->Input->setRules($this->getRowRules($vars));
        if (!$this->Input->validates($vars)) {
            return null;
        }

        // Verify live connectivity and refresh live account count
        try {
            $api = $this->createApiFromArray($vars);
            $profile = $api->getProfile();
            $this->logApiCall($api);

            if (isset($profile['profile']['statistics']['total_users'])) {
                $vars['account_count'] = (string) ((int) $profile['profile']['statistics']['total_users']);
            }
        } catch (\Throwable $e) {
            if (isset($api)) {
                $this->logApiCall($api);
            }
            $this->Input->setErrors([
                'api' => ['connection' => Language::_('Iopanel.!error.api_connection', true, $e->getMessage())],
            ]);

            return null;
        }

        $meta = [];
        foreach ($metaFields as $key) {
            $meta[] = [
                'key' => $key,
                'value' => $vars[$key] ?? '',
                'encrypted' => in_array($key, $encryptedFields, true) ? 1 : 0,
            ];
        }

        return $meta;
    }

    // =========================================================================
    // Package Configuration
    // =========================================================================

    /**
     * Build Package module fields (with live ioPanel package dropdown).
     *
     * @param stdClass|array<string, mixed>|null $vars
     * @return ModuleFields
     */
    public function getPackageFields($vars = null): ModuleFields
    {
        Loader::loadHelpers($this, ['Html']);

        $fields = new ModuleFields();
        $varsObj = is_object($vars) ? $vars : (object) ($vars ?? []);
        $meta = isset($varsObj->meta) ? (array) $varsObj->meta : [];

        // Attempt to live-load packages from the selected server or server group
        $packages = [];
        $moduleRow = $this->resolvePackageModuleRow($varsObj);
        if ($moduleRow) {
            try {
                $api = $this->getApi($moduleRow);
                foreach ($api->listPackages() as $pkg) {
                    $name = (string) ($pkg['name'] ?? '');
                    if ($name === '') {
                        continue;
                    }
                    $disk = isset($pkg['max_disk_limit'])
                        ? ($pkg['max_disk_limit'] === 'unlimited' ? 'Unlimited Disk' : $this->formatBytes((float) $pkg['max_disk_limit']) . ' Disk')
                        : '';
                    $bw = isset($pkg['max_bandwidth_limit'])
                        ? ($pkg['max_bandwidth_limit'] === 'unlimited' ? 'Unlimited BW' : $this->formatBytes((float) $pkg['max_bandwidth_limit']) . ' BW')
                        : '';
                    $detail = trim(implode(' / ', array_filter([$disk, $bw])));
                    $packages[$name] = $detail !== '' ? $name . ' (' . $detail . ')' : $name;
                }
                $this->logApiCall($api);
            } catch (\Throwable $ignored) {
                // Fall back to text input when server is unreachable or unselected
            }
        }

        // Package selector or text input fallback
        $packageLabel = $fields->label(Language::_('Iopanel.package_fields.package', true), 'iopanel_package');
        if (!empty($packages)) {
            $packageLabel->attach(
                $fields->fieldSelect(
                    'meta[package]',
                    $packages,
                    $meta['package'] ?? 'default',
                    ['id' => 'iopanel_package']
                )
            );
        } else {
            $packageLabel->attach(
                $fields->fieldText(
                    'meta[package]',
                    $meta['package'] ?? 'default',
                    ['id' => 'iopanel_package']
                )
            );
        }
        $fields->setField($packageLabel);

        // SSH Shell Access
        $shellLabel = $fields->label(Language::_('Iopanel.package_fields.shell', true), 'iopanel_shell');
        $shellLabel->attach(
            $fields->fieldSelect(
                'meta[shell]',
                [
                    'default' => Language::_('Iopanel.package_fields.shell_default', true),
                    '/bin/false' => Language::_('Iopanel.package_fields.shell_false', true),
                    '/bin/bash' => Language::_('Iopanel.package_fields.shell_bash', true),
                ],
                $meta['shell'] ?? 'default',
                ['id' => 'iopanel_shell']
            )
        );
        $fields->setField($shellLabel);

        // Automated Backups checkbox
        $backupChecked = !array_key_exists('backup', $meta) || $this->isTruthy($meta['backup'], true);
        $backupLabel = $fields->label(Language::_('Iopanel.package_fields.backup', true), 'iopanel_backup');
        $backupLabel->attach(
            $fields->fieldCheckbox(
                'meta[backup]',
                'true',
                $backupChecked,
                ['id' => 'iopanel_backup']
            )
        );
        $fields->setField($backupLabel);

        // AutoSSL checkbox
        $autoSslChecked = !array_key_exists('auto_ssl', $meta) || $this->isTruthy($meta['auto_ssl'], true);
        $autoSslLabel = $fields->label(Language::_('Iopanel.package_fields.auto_ssl', true), 'iopanel_auto_ssl');
        $autoSslLabel->attach(
            $fields->fieldCheckbox(
                'meta[auto_ssl]',
                'true',
                $autoSslChecked,
                ['id' => 'iopanel_auto_ssl']
            )
        );
        $fields->setField($autoSslLabel);

        // Dedicated IPv4 mode
        $dedicatedIpLabel = $fields->label(Language::_('Iopanel.package_fields.dedicated_ip', true), 'iopanel_dedicated_ip');
        $dedicatedIpLabel->attach(
            $fields->fieldSelect(
                'meta[dedicated_ip]',
                [
                    'shared' => Language::_('Iopanel.package_fields.dedicated_ip_shared', true),
                    'auto' => Language::_('Iopanel.package_fields.dedicated_ip_auto', true),
                ],
                $meta['dedicated_ip'] ?? 'shared',
                ['id' => 'iopanel_dedicated_ip']
            )
        );
        $fields->setField($dedicatedIpLabel);

        // Optional Username Prefix
        $prefixLabel = $fields->label(Language::_('Iopanel.package_fields.username_prefix', true), 'iopanel_username_prefix');
        $prefixField = $fields->fieldText(
            'meta[username_prefix]',
            $meta['username_prefix'] ?? '',
            ['id' => 'iopanel_username_prefix', 'maxlength' => 4]
        );
        $prefixField->attach($fields->tooltip(Language::_('Iopanel.package_fields.tooltip.username_prefix', true)));
        $prefixLabel->attach($prefixField);
        $fields->setField($prefixLabel);

        return $fields;
    }

    /**
     * Validate package fields on package creation.
     *
     * @param array<string, mixed>|null $vars
     * @return array<int, array<string, mixed>>|null
     */
    public function addPackage(array $vars = null)
    {
        return $this->savePackageMeta($vars ?? []);
    }

    /**
     * Validate package fields on package update.
     *
     * @param stdClass $package
     * @param array<string, mixed>|null $vars
     * @return array<int, array<string, mixed>>|null
     */
    public function editPackage($package, array $vars = null)
    {
        return $this->savePackageMeta($vars ?? []);
    }

    // =========================================================================
    // Service Fields & Validation
    // =========================================================================

    /**
     * Admin fields shown when adding a new service.
     *
     * @param stdClass $package
     * @param stdClass|null $vars
     * @return ModuleFields
     */
    public function getAdminAddFields($package, $vars = null): ModuleFields
    {
        Loader::loadHelpers($this, ['Html']);
        $fields = new ModuleFields();
        $v = is_object($vars) ? $vars : (object) ($vars ?? []);

        $domain = $fields->label(Language::_('Iopanel.service_field.domain', true), 'iopanel_domain');
        $domain->attach($fields->fieldText('iopanel_domain', $v->iopanel_domain ?? '', ['id' => 'iopanel_domain']));
        $fields->setField($domain);

        $username = $fields->label(Language::_('Iopanel.service_field.username', true), 'iopanel_username');
        $usernameField = $fields->fieldText('iopanel_username', $v->iopanel_username ?? '', ['id' => 'iopanel_username', 'maxlength' => 12]);
        $usernameField->attach($fields->tooltip(Language::_('Iopanel.service_field.tooltip.username', true)));
        $username->attach($usernameField);
        $fields->setField($username);

        $password = $fields->label(Language::_('Iopanel.service_field.password', true), 'iopanel_password');
        $passwordField = $fields->fieldPassword('iopanel_password', ['id' => 'iopanel_password', 'value' => $v->iopanel_password ?? '']);
        $passwordField->attach($fields->tooltip(Language::_('Iopanel.service_field.tooltip.password', true)));
        $password->attach($passwordField);
        $fields->setField($password);

        $confirm = $fields->label(Language::_('Iopanel.service_field.confirm_password', true), 'iopanel_confirm_password');
        $confirm->attach($fields->fieldPassword('iopanel_confirm_password', ['id' => 'iopanel_confirm_password', 'value' => $v->iopanel_confirm_password ?? '']));
        $fields->setField($confirm);

        return $fields;
    }

    /**
     * Client fields shown during order checkout.
     *
     * @param stdClass $package
     * @param stdClass|null $vars
     * @return ModuleFields
     */
    public function getClientAddFields($package, $vars = null): ModuleFields
    {
        Loader::loadHelpers($this, ['Html']);
        $fields = new ModuleFields();
        $v = is_object($vars) ? $vars : (object) ($vars ?? []);

        $domain = $fields->label(Language::_('Iopanel.service_field.domain', true), 'iopanel_domain');
        $domain->attach($fields->fieldText('iopanel_domain', $v->iopanel_domain ?? ($v->domain ?? ''), ['id' => 'iopanel_domain', 'placeholder' => 'example.com']));
        $fields->setField($domain);

        return $fields;
    }

    /**
     * Admin fields shown when editing an existing service.
     *
     * @param stdClass $package
     * @param stdClass|null $vars
     * @return ModuleFields
     */
    public function getAdminEditFields($package, $vars = null): ModuleFields
    {
        Loader::loadHelpers($this, ['Html']);
        $fields = new ModuleFields();
        $v = is_object($vars) ? $vars : (object) ($vars ?? []);

        $domain = $fields->label(Language::_('Iopanel.service_field.domain', true), 'iopanel_domain');
        $domain->attach($fields->fieldText('iopanel_domain', $v->iopanel_domain ?? '', ['id' => 'iopanel_domain']));
        $fields->setField($domain);

        $username = $fields->label(Language::_('Iopanel.service_field.username', true), 'iopanel_username');
        $username->attach($fields->fieldText('iopanel_username', $v->iopanel_username ?? '', ['id' => 'iopanel_username', 'maxlength' => 12]));
        $fields->setField($username);

        $password = $fields->label(Language::_('Iopanel.service_field.password', true), 'iopanel_password');
        $password->attach($fields->fieldPassword('iopanel_password', ['id' => 'iopanel_password', 'value' => $v->iopanel_password ?? '']));
        $fields->setField($password);

        $ip = $fields->label(Language::_('Iopanel.service_field.ip', true), 'iopanel_ip');
        $ip->attach($fields->fieldText('iopanel_ip', $v->iopanel_ip ?? '', ['id' => 'iopanel_ip']));
        $fields->setField($ip);

        return $fields;
    }

    /**
     * Validate service input before adding.
     *
     * @param stdClass $package
     * @param array<string, mixed>|null $vars
     * @return bool
     */
    public function validateService($package, array $vars = null): bool
    {
        $this->Input->setRules($this->getServiceRules($vars ?? [], false));

        return $this->Input->validates($vars ?? []);
    }

    /**
     * Validate service input before editing.
     *
     * @param stdClass $service
     * @param array<string, mixed>|null $vars
     * @return bool
     */
    public function validateServiceEdit($service, array $vars = null): bool
    {
        $this->Input->setRules($this->getServiceRules($vars ?? [], true));

        return $this->Input->validates($vars ?? []);
    }

    // =========================================================================
    // Service Provisioning Lifecycle
    // =========================================================================

    /**
     * Provision a new hosting account in ioPanel.
     *
     * @param stdClass $package
     * @param array<string, mixed>|null $vars
     * @param stdClass|null $parent_package
     * @param stdClass|null $parent_service
     * @param string $status
     * @return array<int, array<string, mixed>>|null
     */
    public function addService(
        $package,
        array $vars = null,
        $parent_package = null,
        $parent_service = null,
        $status = 'pending'
    ) {
        $vars = $vars ?? [];
        $row = $this->getModuleRow();

        if (!$row) {
            $this->Input->setErrors([
                'module_row' => ['missing' => Language::_('Iopanel.!error.api.internal', true, 'No ioPanel server is assigned to this package.')],
            ]);

            return null;
        }

        $this->validateService($package, $vars);
        if ($this->Input->errors()) {
            return null;
        }

        $domain = strtolower(trim((string) ($vars['iopanel_domain'] ?? '')));
        $prefix = (string) ($package->meta->username_prefix ?? '');
        $username = $this->normalizeUsername((string) ($vars['iopanel_username'] ?? ''), $domain, $prefix);
        $password = $this->ensureValidPassword((string) ($vars['iopanel_password'] ?? ''));
        $assignedIp = trim((string) ($vars['iopanel_ip'] ?? ($row->meta->ip_address ?? '')));

        if (($vars['use_module'] ?? 'false') === 'true') {
            $clientEmail = $this->resolveClientEmail($vars);
            $ioPackage = $this->resolvePackageName($package, $vars);
            $shell = $this->resolveShellOption($package, $vars);
            $backup = $this->resolveBoolPackageOption($package, $vars, 'backup', 'backup', true);
            $autoSsl = $this->resolveBoolPackageOption($package, $vars, 'auto_ssl', 'auto_ssl', true);
            $dedicatedIpMode = $this->resolveDedicatedIpMode($package, $vars);

            $payload = [
                'username' => $username,
                'password' => $password,
                'package' => $ioPackage,
                'primary_domain' => $domain,
                'email' => $clientEmail,
                'backup' => $backup,
                'auto_ssl' => $autoSsl,
            ];

            if ($shell !== null) {
                $payload['shell'] = $shell;
            }

            try {
                $api = $this->getApi($row);
                $api->createAccount($payload);
                $this->logApiCall($api);

                // Optional dedicated IPv4 auto-assignment (root only)
                if ($dedicatedIpMode === 'auto') {
                    $availableIp = $this->findAvailableIpv4($api);
                    if ($availableIp !== null) {
                        try {
                            $api->changeAccountIp($username, ['ip' => $availableIp]);
                            $this->logApiCall($api);
                            $assignedIp = $availableIp;
                        } catch (\Throwable $ignored) {
                            $this->logApiCall($api);
                        }
                    }
                }

                // Read back assigned IPv4 from ioPanel
                try {
                    $account = $api->getAccount($username);
                    if (!empty($account['ipv4'])) {
                        $assignedIp = (string) $account['ipv4'];
                    }
                } catch (\Throwable $ignored) {
                    // Non-fatal
                }

                $this->adjustServerAccountCount($row, 1);
            } catch (\Throwable $e) {
                if (isset($api)) {
                    $this->logApiCall($api);
                }
                $this->Input->setErrors([
                    'api' => ['internal' => Language::_('Iopanel.!error.api.internal', true, $e->getMessage())],
                ]);

                return null;
            }
        }

        return [
            ['key' => 'iopanel_domain', 'value' => $domain, 'encrypted' => 0],
            ['key' => 'iopanel_username', 'value' => $username, 'encrypted' => 0],
            ['key' => 'iopanel_password', 'value' => $password, 'encrypted' => 1],
            ['key' => 'iopanel_ip', 'value' => $assignedIp, 'encrypted' => 0],
        ];
    }

    /**
     * Edit an existing ioPanel service (domain, password, or IP updates).
     *
     * @param stdClass $package
     * @param stdClass $service
     * @param array<string, mixed>|null $vars
     * @param stdClass|null $parent_package
     * @param stdClass|null $parent_service
     * @return array<int, array<string, mixed>>|null
     */
    public function editService(
        $package,
        $service,
        array $vars = null,
        $parent_package = null,
        $parent_service = null
    ) {
        $vars = $vars ?? [];
        $row = $this->getModuleRow();
        $serviceFields = $this->serviceFieldsToObject($service->fields);

        $this->validateServiceEdit($service, $vars);
        if ($this->Input->errors()) {
            return null;
        }

        $currentDomain = strtolower(trim((string) ($serviceFields->iopanel_domain ?? '')));
        $currentUsername = strtolower(trim((string) ($serviceFields->iopanel_username ?? '')));
        $currentPassword = (string) ($serviceFields->iopanel_password ?? '');
        $currentIp = trim((string) ($serviceFields->iopanel_ip ?? ''));

        $newDomain = strtolower(trim((string) ($vars['iopanel_domain'] ?? $currentDomain)));
        $newUsername = strtolower(trim((string) ($vars['iopanel_username'] ?? $currentUsername)));
        $newPassword = (string) ($vars['iopanel_password'] ?? '');
        $finalPassword = $newPassword !== '' ? $newPassword : $currentPassword;
        $newIp = trim((string) ($vars['iopanel_ip'] ?? $currentIp));

        if (($vars['use_module'] ?? 'false') === 'true' && $row && $currentUsername !== '') {
            $updatePayload = [];
            if ($newDomain !== '' && $newDomain !== $currentDomain) {
                $updatePayload['primary_domain'] = $newDomain;
            }
            if ($newPassword !== '' && $newPassword !== $currentPassword) {
                $updatePayload['password'] = $newPassword;
            }

            try {
                $api = $this->getApi($row);
                if (!empty($updatePayload)) {
                    $api->updateAccount($currentUsername, $updatePayload);
                    $this->logApiCall($api);
                }

                if ($newIp !== '' && $newIp !== $currentIp && filter_var($newIp, FILTER_VALIDATE_IP)) {
                    $api->changeAccountIp($currentUsername, ['ip' => $newIp]);
                    $this->logApiCall($api);
                }
            } catch (\Throwable $e) {
                if (isset($api)) {
                    $this->logApiCall($api);
                }
                $this->Input->setErrors([
                    'api' => ['internal' => Language::_('Iopanel.!error.api.internal', true, $e->getMessage())],
                ]);

                return null;
            }
        }

        return [
            ['key' => 'iopanel_domain', 'value' => $newDomain, 'encrypted' => 0],
            ['key' => 'iopanel_username', 'value' => $newUsername !== '' ? $newUsername : $currentUsername, 'encrypted' => 0],
            ['key' => 'iopanel_password', 'value' => $finalPassword, 'encrypted' => 1],
            ['key' => 'iopanel_ip', 'value' => $newIp, 'encrypted' => 0],
        ];
    }

    /**
     * Terminate / delete an ioPanel account when the service is canceled.
     *
     * @param stdClass $package
     * @param stdClass $service
     * @param stdClass|null $parent_package
     * @param stdClass|null $parent_service
     * @return null
     */
    public function cancelService($package, $service, $parent_package = null, $parent_service = null)
    {
        $row = $this->getModuleRow();
        $serviceFields = $this->serviceFieldsToObject($service->fields);
        $username = strtolower(trim((string) ($serviceFields->iopanel_username ?? '')));

        if (!$row || $username === '') {
            return null;
        }

        try {
            $api = $this->getApi($row);
            $api->deleteAccount($username);
            $this->logApiCall($api);
            $this->adjustServerAccountCount($row, -1);
        } catch (\Throwable $e) {
            if (isset($api)) {
                $this->logApiCall($api);
            }
            $this->Input->setErrors([
                'api' => ['internal' => Language::_('Iopanel.!error.api.internal', true, $e->getMessage())],
            ]);
        }

        return null;
    }

    /**
     * Suspend an ioPanel account.
     *
     * @param stdClass $package
     * @param stdClass $service
     * @param stdClass|null $parent_package
     * @param stdClass|null $parent_service
     * @return null
     */
    public function suspendService($package, $service, $parent_package = null, $parent_service = null)
    {
        $row = $this->getModuleRow();
        $serviceFields = $this->serviceFieldsToObject($service->fields);
        $username = strtolower(trim((string) ($serviceFields->iopanel_username ?? '')));

        if (!$row || $username === '') {
            return null;
        }

        $reason = trim((string) ($service->suspension_reason ?? ''));
        if ($reason === '') {
            $reason = 'Suspended via Blesta';
        }

        try {
            $api = $this->getApi($row);
            $api->suspendAccount($username, $reason);
            $this->logApiCall($api);
        } catch (\Throwable $e) {
            if (isset($api)) {
                $this->logApiCall($api);
            }
            $this->Input->setErrors([
                'api' => ['internal' => Language::_('Iopanel.!error.api.internal', true, $e->getMessage())],
            ]);
        }

        return null;
    }

    /**
     * Unsuspend a suspended ioPanel account.
     *
     * @param stdClass $package
     * @param stdClass $service
     * @param stdClass|null $parent_package
     * @param stdClass|null $parent_service
     * @return null
     */
    public function unsuspendService($package, $service, $parent_package = null, $parent_service = null)
    {
        $row = $this->getModuleRow();
        $serviceFields = $this->serviceFieldsToObject($service->fields);
        $username = strtolower(trim((string) ($serviceFields->iopanel_username ?? '')));

        if (!$row || $username === '') {
            return null;
        }

        try {
            $api = $this->getApi($row);
            $api->unsuspendAccount($username);
            $this->logApiCall($api);
        } catch (\Throwable $e) {
            if (isset($api)) {
                $this->logApiCall($api);
            }
            $this->Input->setErrors([
                'api' => ['internal' => Language::_('Iopanel.!error.api.internal', true, $e->getMessage())],
            ]);
        }

        return null;
    }

    /**
     * Renew a service (no action required in ioPanel).
     *
     * @param stdClass $package
     * @param stdClass $service
     * @param stdClass|null $parent_package
     * @param stdClass|null $parent_service
     * @return null
     */
    public function renewService($package, $service, $parent_package = null, $parent_service = null)
    {
        return null;
    }

    /**
     * Upgrade or downgrade an ioPanel account's hosting package and defaults.
     *
     * @param stdClass $package_from
     * @param stdClass $package_to
     * @param stdClass $service
     * @param stdClass|null $parent_package
     * @param stdClass|null $parent_service
     * @return null
     */
    public function changeServicePackage(
        $package_from,
        $package_to,
        $service,
        $parent_package = null,
        $parent_service = null
    ) {
        $row = $this->getModuleRow();
        $serviceFields = $this->serviceFieldsToObject($service->fields);
        $username = strtolower(trim((string) ($serviceFields->iopanel_username ?? '')));

        if (!$row || $username === '') {
            return null;
        }

        $vars = ['configoptions' => $this->extractServiceConfigOptions($service)];
        $payload = [
            'package' => $this->resolvePackageName($package_to, $vars),
            'backup' => $this->resolveBoolPackageOption($package_to, $vars, 'backup', 'backup', true),
            'auto_ssl' => $this->resolveBoolPackageOption($package_to, $vars, 'auto_ssl', 'auto_ssl', true),
        ];

        $shell = $this->resolveShellOption($package_to, $vars);
        if ($shell !== null) {
            $payload['shell'] = $shell;
        }

        try {
            $api = $this->getApi($row);
            $api->updateAccount($username, $payload);
            $this->logApiCall($api);
        } catch (\Throwable $e) {
            if (isset($api)) {
                $this->logApiCall($api);
            }
            $this->Input->setErrors([
                'api' => ['internal' => Language::_('Iopanel.!error.api.internal', true, $e->getMessage())],
            ]);
        }

        return null;
    }

    // =========================================================================
    // Expandable Service Info Rows (Admin & Client)
    // =========================================================================

    /**
     * Render expandable service info HTML in the Admin interface.
     *
     * @param stdClass $service
     * @param stdClass $package
     * @return string
     */
    public function getAdminServiceInfo($service, $package): string
    {
        $row = $this->getModuleRow();

        $this->view = new View('admin_service_info', 'default');
        $this->view->base_uri = $this->base_uri;
        $this->view->setDefaultView('components' . DS . 'modules' . DS . 'iopanel' . DS);

        Loader::loadHelpers($this, ['Form', 'Html']);

        $this->view->set('module_row', $row);
        $this->view->set('package', $package);
        $this->view->set('service', $service);
        $this->view->set('service_fields', $this->serviceFieldsToObject($service->fields));
        $this->view->set('panel_url', $row ? $this->buildPanelUrl($row) : '');

        return $this->view->fetch();
    }

    /**
     * Render expandable service info HTML in the Client interface.
     *
     * @param stdClass $service
     * @param stdClass $package
     * @return string
     */
    public function getClientServiceInfo($service, $package): string
    {
        $row = $this->getModuleRow();

        $this->view = new View('client_service_info', 'default');
        $this->view->base_uri = $this->base_uri;
        $this->view->setDefaultView('components' . DS . 'modules' . DS . 'iopanel' . DS);

        Loader::loadHelpers($this, ['Form', 'Html']);

        $this->view->set('module_row', $row);
        $this->view->set('package', $package);
        $this->view->set('service', $service);
        $this->view->set('service_fields', $this->serviceFieldsToObject($service->fields));
        $this->view->set('panel_url', $row ? $this->buildPanelUrl($row) : '');

        return $this->view->fetch();
    }

    // =========================================================================
    // Admin & Client Service Tabs
    // =========================================================================

    /**
     * Admin tabs shown on the Service Management page.
     *
     * @param stdClass $package
     * @return array<string, string>
     */
    public function getAdminTabs($package): array
    {
        return [
            'tabStats' => Language::_('Iopanel.tab_stats', true),
        ];
    }

    /**
     * Client tabs shown on the Service Management page.
     *
     * @param stdClass $package
     * @return array<string, array<string, string>>
     */
    public function getClientTabs($package): array
    {
        return [
            'tabClientActions' => [
                'name' => Language::_('Iopanel.tab_client_actions', true),
                'icon' => 'fas fa-bolt',
            ],
            'tabClientStats' => [
                'name' => Language::_('Iopanel.tab_client_stats', true),
                'icon' => 'fas fa-chart-bar',
            ],
        ];
    }

    /**
     * Admin Tab: Live Statistics, Account Info, SSO, & Management Controls.
     *
     * @param stdClass $package
     * @param stdClass $service
     * @param array<string, mixed>|null $get
     * @param array<string, mixed>|null $post
     * @param array<string, mixed>|null $files
     * @return string
     */
    public function tabStats($package, $service, array $get = null, array $post = null, array $files = null): string
    {
        $this->view = new View('tab_stats', 'default');
        $this->view->base_uri = $this->base_uri;
        $this->view->setDefaultView('components' . DS . 'modules' . DS . 'iopanel' . DS);

        Loader::loadHelpers($this, ['Form', 'Html']);

        $row = $this->getModuleRow();
        $serviceFields = $this->serviceFieldsToObject($service->fields);
        $username = strtolower(trim((string) ($serviceFields->iopanel_username ?? '')));

        $account = [];
        $stats = [];
        $ipOptions = ['ipv4' => [], 'ipv6' => []];
        $successMessage = '';
        $errorMessage = '';

        if ($row && $username !== '') {
            try {
                $api = $this->getApi($row);

                // Handle Admin POST actions
                if (!empty($post['iopanel_action'])) {
                    $action = (string) $post['iopanel_action'];

                    if ($action === 'sso_panel') {
                        $token = $api->getLoginToken($username, true);
                        $this->logApiCall($api);
                        $this->redirectExternal($api->buildUserSsoUrl($token));
                    } elseif ($action === 'run_autossl') {
                        $api->runAutoSslForAccount($username);
                        $this->logApiCall($api);
                        $successMessage = Language::_('Iopanel.tab_stats.msg_autossl_started', true);
                    } elseif ($action === 'toggle_shell') {
                        $cur = $api->getAccount($username);
                        $newShell = (($cur['shell'] ?? '/bin/false') === '/bin/bash') ? '/bin/false' : '/bin/bash';
                        $api->updateAccount($username, ['shell' => $newShell]);
                        $this->logApiCall($api);
                        $successMessage = Language::_('Iopanel.tab_stats.msg_settings_updated', true);
                    } elseif ($action === 'toggle_backup') {
                        $cur = $api->getAccount($username);
                        $api->updateAccount($username, ['backup' => !((bool) ($cur['backup'] ?? false))]);
                        $this->logApiCall($api);
                        $successMessage = Language::_('Iopanel.tab_stats.msg_settings_updated', true);
                    } elseif ($action === 'toggle_autossl') {
                        $cur = $api->getAccount($username);
                        $api->updateAccount($username, ['auto_ssl' => !((bool) ($cur['auto_ssl'] ?? false))]);
                        $this->logApiCall($api);
                        $successMessage = Language::_('Iopanel.tab_stats.msg_settings_updated', true);
                    } elseif ($action === 'change_ip') {
                        $cur = $api->getAccount($username);
                        $changed = false;

                        if (!empty($post['ipv4'])) {
                            $newIpv4 = trim((string) $post['ipv4']);
                            if (filter_var($newIpv4, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && $newIpv4 !== ($cur['ipv4'] ?? '')) {
                                $api->changeAccountIp($username, ['ip' => $newIpv4]);
                                $this->logApiCall($api);
                                $this->updateServiceField($service->id, 'iopanel_ip', $newIpv4, false);
                                $changed = true;
                            }
                        }

                        if (isset($post['ipv6'])) {
                            $newIpv6 = trim((string) $post['ipv6']);
                            $curIpv6 = (string) ($cur['ipv6'] ?? '');
                            if ($newIpv6 === '__unassign__' && $curIpv6 !== '') {
                                $api->changeAccountIp($username, ['unassign_ipv6' => true]);
                                $this->logApiCall($api);
                                $changed = true;
                            } elseif ($newIpv6 !== '' && $newIpv6 !== '__unassign__' && filter_var($newIpv6, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) && $newIpv6 !== $curIpv6) {
                                $api->changeAccountIp($username, ['ip' => $newIpv6]);
                                $this->logApiCall($api);
                                $changed = true;
                            }
                        }

                        if ($changed) {
                            $successMessage = Language::_('Iopanel.tab_stats.msg_ip_updated', true);
                        }
                    }
                }

                $account = $api->getAccount($username);
                try {
                    $stats = $api->getAccountStatistics($username);
                } catch (\Throwable $ignored) {
                    // Statistics optional if scope limited
                }

                try {
                    foreach ($api->listIpAddresses() as $ipRow) {
                        $addr = (string) ($ipRow['public_address'] ?? ($ipRow['address'] ?? ''));
                        $family = strtoupper((string) ($ipRow['family'] ?? ''));
                        if ($addr === '') {
                            continue;
                        }
                        if ($family === 'IPV4') {
                            $ipOptions['ipv4'][$addr] = $addr;
                        } elseif ($family === 'IPV6') {
                            $ipOptions['ipv6'][$addr] = $addr;
                        }
                    }
                } catch (\Throwable $ignored) {
                    // Reseller tokens do not have access to server IP list
                }
            } catch (\Throwable $e) {
                $errorMessage = $e->getMessage();
            }
        }

        $this->view->set('account', $account);
        $this->view->set('stats', $stats);
        $this->view->set('quotas', $this->buildQuotaList($stats));
        $this->view->set('ip_options', $ipOptions);
        $this->view->set('service_fields', $serviceFields);
        $this->view->set('panel_url', $row ? $this->buildPanelUrl($row) : '');
        $this->view->set('success_message', $successMessage);
        $this->view->set('error_message', $errorMessage);

        return $this->view->fetch();
    }

    /**
     * Client Tab: One-Click SSO, Password Change, AutoSSL, Backups, & Quick Email Manager.
     *
     * @param stdClass $package
     * @param stdClass $service
     * @param array<string, mixed>|null $get
     * @param array<string, mixed>|null $post
     * @param array<string, mixed>|null $files
     * @return string
     */
    public function tabClientActions($package, $service, array $get = null, array $post = null, array $files = null): string
    {
        $this->view = new View('tab_client_actions', 'default');
        $this->view->base_uri = $this->base_uri;
        $this->view->setDefaultView('components' . DS . 'modules' . DS . 'iopanel' . DS);

        Loader::loadHelpers($this, ['Form', 'Html']);

        $row = $this->getModuleRow();
        $serviceFields = $this->serviceFieldsToObject($service->fields);
        $username = strtolower(trim((string) ($serviceFields->iopanel_username ?? '')));
        $domain = strtolower(trim((string) ($serviceFields->iopanel_domain ?? '')));

        $successMessage = '';
        $errorMessage = '';
        $mailDomains = [];
        $emailAccounts = [];
        $backupInfo = null;
        $isActive = strtolower((string) ($service->status ?? '')) === 'active';

        if ($row && $username !== '' && $isActive) {
            try {
                $api = $this->getApi($row);

                // Handle Client POST actions
                if (!empty($post['iopanel_action'])) {
                    $action = (string) $post['iopanel_action'];

                    if ($action === 'sso_panel') {
                        $token = $api->getLoginToken($username, true);
                        $this->logApiCall($api);
                        $this->redirectExternal($api->buildUserSsoUrl($token));
                    } elseif ($action === 'sso_phpmyadmin') {
                        $pmaToken = $api->createPhpMyAdminToken($username);
                        $this->logApiCall($api);
                        $this->redirectExternal($api->buildPhpMyAdminSsoUrl($pmaToken));
                    } elseif ($action === 'sso_webmail') {
                        $mailbox = strtolower(trim((string) ($post['mailbox'] ?? '')));
                        if ($mailbox === '' && $domain !== '') {
                            $mailbox = $username . '@' . $domain;
                        }
                        try {
                            $wmToken = ($mailbox !== '' && filter_var($mailbox, FILTER_VALIDATE_EMAIL))
                                ? $api->createWebmailSession($username, $mailbox)
                                : null;
                            $this->logApiCall($api);
                            $this->redirectExternal($api->buildWebmailSsoUrl($wmToken));
                        } catch (\Throwable $ignored) {
                            $this->redirectExternal($api->buildWebmailSsoUrl(null));
                        }
                    } elseif ($action === 'change_password') {
                        $newPass = (string) ($post['iopanel_password'] ?? '');
                        $confirmPass = (string) ($post['iopanel_confirm_password'] ?? '');

                        $passErr = $this->validatePasswordFormat($newPass);
                        if ($passErr !== null) {
                            $errorMessage = $passErr;
                        } elseif ($newPass !== $confirmPass) {
                            $errorMessage = Language::_('Iopanel.!error.iopanel_password.matches', true);
                        } else {
                            $api->updateAccount($username, ['password' => $newPass]);
                            $this->logApiCall($api);
                            $this->updateServiceField($service->id, 'iopanel_password', $newPass, true);
                            $successMessage = Language::_('Iopanel.tab_client_actions.msg_password_updated', true);
                        }
                    } elseif ($action === 'run_autossl') {
                        $api->runAutoSslForAccount($username);
                        $this->logApiCall($api);
                        $successMessage = Language::_('Iopanel.tab_client_actions.msg_autossl_started', true);
                    } elseif ($action === 'create_backup') {
                        $api->createUserFullBackup($username);
                        $this->logApiCall($api);
                        $successMessage = Language::_('Iopanel.tab_client_actions.msg_backup_started', true);
                    } elseif ($action === 'create_email') {
                        $localPart = strtolower(trim((string) ($post['email_user'] ?? '')));
                        $emailDomain = strtolower(trim((string) ($post['email_domain'] ?? $domain)));
                        $emailPass = (string) ($post['email_password'] ?? '');
                        $emailQuota = max(0, (int) ($post['email_quota'] ?? 0));

                        if ($localPart === '' || !preg_match('/^[a-z0-9._+-]+$/', $localPart) || $emailDomain === '') {
                            $errorMessage = Language::_('Iopanel.!error.email.invalid', true);
                        } elseif (strlen($emailPass) < 8 || strlen($emailPass) > 128) {
                            $errorMessage = Language::_('Iopanel.!error.email.password', true);
                        } else {
                            $fullEmail = $localPart . '@' . $emailDomain;
                            $api->createEmailAccount($username, $fullEmail, $emailPass, $emailQuota);
                            $this->logApiCall($api);
                            $successMessage = Language::_('Iopanel.tab_client_actions.msg_email_created', true, $fullEmail);
                        }
                    }
                }

                // Load domains eligible for email, existing mailboxes, and backup job state
                try {
                    foreach ($api->listUserDomains($username) as $d) {
                        if (($d['type'] ?? '') !== 'alias' && !empty($d['domain'])) {
                            $mailDomains[(string) $d['domain']] = '@' . (string) $d['domain'];
                        }
                    }
                } catch (\Throwable $ignored) {
                    // Fallback below
                }
                if (empty($mailDomains) && $domain !== '') {
                    $mailDomains[$domain] = '@' . $domain;
                }

                try {
                    $emailAccounts = $api->listEmailAccounts($username);
                } catch (\Throwable $ignored) {
                    $emailAccounts = [];
                }

                try {
                    $backupInfo = $api->getUserBackups($username);
                } catch (\Throwable $ignored) {
                    $backupInfo = null;
                }
            } catch (\Throwable $e) {
                $errorMessage = $e->getMessage();
            }
        }

        $this->view->set('is_active', $isActive);
        $this->view->set('service_fields', $serviceFields);
        $this->view->set('mail_domains', $mailDomains);
        $this->view->set('email_accounts', $emailAccounts);
        $this->view->set('backup_info', $backupInfo);
        $this->view->set('success_message', $successMessage);
        $this->view->set('error_message', $errorMessage);

        return $this->view->fetch();
    }

    /**
     * Client Tab: Live Disk/Bandwidth Gauges, Quotas, & Hosting Details.
     *
     * @param stdClass $package
     * @param stdClass $service
     * @param array<string, mixed>|null $get
     * @param array<string, mixed>|null $post
     * @param array<string, mixed>|null $files
     * @return string
     */
    public function tabClientStats($package, $service, array $get = null, array $post = null, array $files = null): string
    {
        $this->view = new View('tab_client_stats', 'default');
        $this->view->base_uri = $this->base_uri;
        $this->view->setDefaultView('components' . DS . 'modules' . DS . 'iopanel' . DS);

        Loader::loadHelpers($this, ['Form', 'Html']);

        $row = $this->getModuleRow();
        $serviceFields = $this->serviceFieldsToObject($service->fields);
        $username = strtolower(trim((string) ($serviceFields->iopanel_username ?? '')));

        $account = [];
        $stats = [];
        $nameservers = [];
        $errorMessage = '';

        if ($row && $username !== '') {
            try {
                $api = $this->getApi($row);
                $account = $api->getAccount($username);

                try {
                    $stats = $api->getAccountStatistics($username);
                } catch (\Throwable $ignored) {
                    // Optional
                }

                try {
                    $nameservers = $api->getNameservers();
                } catch (\Throwable $ignored) {
                    // Fallback to server row nameservers below
                }
            } catch (\Throwable $e) {
                $errorMessage = $e->getMessage();
            }
        }

        if (empty($nameservers) && $row && !empty($row->meta->name_servers) && is_array($row->meta->name_servers)) {
            $nameservers = $row->meta->name_servers;
        }

        $this->view->set('account', $account);
        $this->view->set('stats', $stats);
        $this->view->set('quotas', $this->buildQuotaList($stats));
        $this->view->set('nameservers', $nameservers);
        $this->view->set('service_fields', $serviceFields);
        $this->view->set('module_row', $row);
        $this->view->set('panel_url', $row ? $this->buildPanelUrl($row) : '');
        $this->view->set('error_message', $errorMessage);

        return $this->view->fetch();
    }

    // =========================================================================
    // Validation Rules & Internal Helpers
    // =========================================================================

    /**
     * Validation rules for adding/editing an ioPanel server row.
     *
     * @param array<string, mixed> $vars
     * @return array<string, array<string, mixed>>
     */
    private function getRowRules(array &$vars): array
    {
        return [
            'server_name' => [
                'empty' => [
                    'rule' => 'isEmpty',
                    'negate' => true,
                    'message' => Language::_('Iopanel.!error.server_name_valid', true),
                ],
            ],
            'host_name' => [
                'format' => [
                    'rule' => [[$this, 'validateHostName']],
                    'message' => Language::_('Iopanel.!error.host_name_valid', true),
                ],
            ],
            'port' => [
                'valid' => [
                    'rule' => [[$this, 'validatePort']],
                    'message' => Language::_('Iopanel.!error.port_valid', true),
                ],
            ],
            'api_token' => [
                'auth' => [
                    'rule' => static function ($apiToken) use ($vars): bool {
                        $token = trim((string) $apiToken);
                        $user = trim((string) ($vars['user_name'] ?? ''));
                        $pass = (string) ($vars['password'] ?? '');

                        return $token !== '' || ($user !== '' && $pass !== '');
                    },
                    'message' => Language::_('Iopanel.!error.auth_valid', true),
                ],
            ],
            'account_limit' => [
                'valid' => [
                    'if_set' => true,
                    'rule' => static function ($val): bool {
                        $trimmed = trim((string) $val);

                        return $trimmed === '' || (ctype_digit($trimmed) && (int) $trimmed >= 0);
                    },
                    'message' => Language::_('Iopanel.!error.account_limit_valid', true),
                ],
            ],
            'name_servers' => [
                'valid' => [
                    'if_set' => true,
                    'rule' => [[$this, 'validateNameServers']],
                    'message' => Language::_('Iopanel.!error.name_servers_valid', true),
                ],
            ],
        ];
    }

    /**
     * Validate and build package meta array.
     *
     * @param array<string, mixed> $vars
     * @return array<int, array<string, mixed>>|null
     */
    private function savePackageMeta(array $vars)
    {
        $metaInput = isset($vars['meta']) && is_array($vars['meta']) ? $vars['meta'] : [];
        $metaInput['backup'] = !empty($metaInput['backup']) ? 'true' : 'false';
        $metaInput['auto_ssl'] = !empty($metaInput['auto_ssl']) ? 'true' : 'false';
        $metaInput['shell'] = (string) ($metaInput['shell'] ?? 'default');
        $metaInput['dedicated_ip'] = (string) ($metaInput['dedicated_ip'] ?? 'shared');
        $metaInput['username_prefix'] = strtolower(trim((string) ($metaInput['username_prefix'] ?? '')));

        $vars['meta'] = $metaInput;

        $rules = [
            'meta[package]' => [
                'empty' => [
                    'rule' => 'isEmpty',
                    'negate' => true,
                    'message' => Language::_('Iopanel.!error.meta[package].empty', true),
                ],
            ],
            'meta[shell]' => [
                'valid' => [
                    'rule' => ['in_array', ['default', '/bin/false', '/bin/bash']],
                    'message' => Language::_('Iopanel.!error.meta[shell].valid', true),
                ],
            ],
            'meta[username_prefix]' => [
                'valid' => [
                    'if_set' => true,
                    'rule' => static function ($val): bool {
                        $s = trim((string) $val);

                        return $s === '' || (bool) preg_match('/^[a-z0-9]{1,4}$/', $s);
                    },
                    'message' => Language::_('Iopanel.!error.meta[username_prefix].valid', true),
                ],
            ],
        ];

        $this->Input->setRules($rules);
        if (!$this->Input->validates($vars)) {
            return null;
        }

        $meta = [];
        foreach (['package', 'shell', 'backup', 'auto_ssl', 'dedicated_ip', 'username_prefix'] as $key) {
            $meta[] = [
                'key' => $key,
                'value' => $metaInput[$key] ?? '',
                'encrypted' => 0,
            ];
        }

        return $meta;
    }

    /**
     * Service field validation rules.
     *
     * @param array<string, mixed> $vars
     * @return array<string, array<string, mixed>>
     */
    private function getServiceRules(array $vars, bool $edit): array
    {
        $rules = [
            'iopanel_domain' => [
                'format' => [
                    'rule' => [[$this, 'validateDomain']],
                    'message' => Language::_('Iopanel.!error.iopanel_domain.format', true),
                ],
            ],
            'iopanel_username' => [
                'format' => [
                    'if_set' => true,
                    'rule' => static function ($val): bool {
                        $s = strtolower(trim((string) $val));

                        return $s === '' || (bool) preg_match('/^[a-z][a-z0-9]{2,11}$/', $s);
                    },
                    'message' => Language::_('Iopanel.!error.iopanel_username.format', true),
                ],
            ],
            'iopanel_password' => [
                'valid' => [
                    'if_set' => true,
                    'rule' => function ($val): bool {
                        $s = (string) $val;

                        return $s === '' || $this->validatePasswordFormat($s) === null;
                    },
                    'message' => Language::_('Iopanel.!error.iopanel_password.valid', true),
                ],
            ],
        ];

        if (!$edit && !empty($vars['iopanel_password']) && isset($vars['iopanel_confirm_password'])) {
            $rules['iopanel_password']['matches'] = [
                'rule' => ['compares', '==', (string) $vars['iopanel_confirm_password']],
                'message' => Language::_('Iopanel.!error.iopanel_password.matches', true),
            ];
        }

        if ($edit) {
            $rules['iopanel_domain']['format']['if_set'] = true;
        }

        return $rules;
    }

    /**
     * Validate a hostname or IP address.
     */
    public function validateHostName(string $host): bool
    {
        $clean = trim((string) preg_replace('#^https?://#i', '', $host));
        $clean = rtrim($clean, '/');
        if ($clean === '') {
            return false;
        }
        if (filter_var($clean, FILTER_VALIDATE_IP)) {
            return true;
        }

        return (bool) preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/i', $clean);
    }

    /**
     * Validate a TCP port (1-65535).
     */
    public function validatePort($port): bool
    {
        $p = trim((string) $port);

        return ctype_digit($p) && (int) $p >= 1 && (int) $p <= 65535;
    }

    /**
     * Validate a domain FQDN.
     */
    public function validateDomain(string $domain): bool
    {
        $d = strtolower(trim($domain));

        return (bool) preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $d);
    }

    /**
     * Validate an array of nameserver FQDNs.
     *
     * @param mixed $nameservers
     */
    public function validateNameServers($nameservers): bool
    {
        if (!is_array($nameservers)) {
            return true;
        }

        foreach ($nameservers as $ns) {
            $clean = trim((string) $ns);
            if ($clean !== '' && !$this->validateDomain($clean)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Instantiate IopanelApi from a Blesta module row object.
     *
     * @param stdClass $moduleRow
     */
    private function getApi($moduleRow): IopanelApi
    {
        $meta = $moduleRow->meta;

        return $this->createApiFromArray([
            'host_name' => (string) ($meta->host_name ?? ''),
            'ip_address' => (string) ($meta->ip_address ?? ''),
            'port' => (string) ($meta->port ?? '2083'),
            'use_ssl' => (string) ($meta->use_ssl ?? 'true'),
            'verify_ssl' => (string) ($meta->verify_ssl ?? 'true'),
            'api_token' => (string) ($meta->api_token ?? ''),
            'user_name' => (string) ($meta->user_name ?? ''),
            'password' => (string) ($meta->password ?? ''),
        ]);
    }

    /**
     * Instantiate IopanelApi from an associative array.
     *
     * @param array<string, mixed> $config
     */
    private function createApiFromArray(array $config): IopanelApi
    {
        Loader::load(dirname(__FILE__) . DS . 'apis' . DS . 'iopanel_api.php');

        $host = trim((string) ($config['host_name'] ?? ''));
        if ($host === '') {
            $host = trim((string) ($config['ip_address'] ?? ''));
        }

        $port = (int) ($config['port'] ?? 2083);
        $useSsl = $this->isTruthy($config['use_ssl'] ?? 'true', true);
        $verifySsl = $this->isTruthy($config['verify_ssl'] ?? 'true', true);

        return new IopanelApi(
            $host,
            $port > 0 ? $port : 2083,
            $useSsl,
            $verifySsl,
            (string) ($config['api_token'] ?? ''),
            (string) ($config['user_name'] ?? ''),
            (string) ($config['password'] ?? '')
        );
    }

    /**
     * Record the last sanitized API request/response in Blesta's Module Log.
     */
    private function logApiCall(IopanelApi $api): void
    {
        $entry = $api->getLastLog();
        if (!$entry) {
            return;
        }

        $this->log((string) $entry['url'], (string) $entry['input'], 'input', (bool) $entry['success']);
        $this->log((string) $entry['url'], (string) $entry['output'], 'output', (bool) $entry['success']);
    }

    /**
     * Resolve the module row to query when loading packages in Package Setup.
     *
     * @param stdClass $vars
     * @return stdClass|null
     */
    private function resolvePackageModuleRow($vars)
    {
        if (!empty($vars->module_row) && (int) $vars->module_row > 0) {
            return $this->getModuleRow((int) $vars->module_row);
        }

        if (!empty($vars->module_group)) {
            $rows = $this->getModuleRows((int) $vars->module_group);
            if (!empty($rows)) {
                return $rows[0];
            }
        }

        $rows = $this->getModuleRows();

        return !empty($rows) ? $rows[0] : null;
    }

    /**
     * Build public panel URL from module row.
     *
     * @param stdClass $moduleRow
     */
    private function buildPanelUrl($moduleRow): string
    {
        $host = trim((string) ($moduleRow->meta->host_name ?? ''));
        if ($host === '') {
            $host = trim((string) ($moduleRow->meta->ip_address ?? ''));
        }
        $host = rtrim((string) preg_replace('#^https?://#i', '', $host), '/');
        if ($host === '') {
            return '';
        }

        $port = (int) ($moduleRow->meta->port ?? 2083);
        $scheme = $this->isTruthy($moduleRow->meta->use_ssl ?? 'true', true) ? 'https' : 'http';

        return sprintf('%s://%s:%d', $scheme, $host, $port > 0 ? $port : 2083);
    }

    /**
     * Resolve the client's email address from Blesta Clients model.
     *
     * @param array<string, mixed> $vars
     */
    private function resolveClientEmail(array $vars): string
    {
        $clientId = (int) ($vars['client_id'] ?? 0);
        if ($clientId > 0) {
            Loader::loadModels($this, ['Clients']);
            $client = $this->Clients->get($clientId, false);
            if ($client && !empty($client->email)) {
                return strtolower(trim((string) $client->email));
            }
        }

        $domain = strtolower(trim((string) ($vars['iopanel_domain'] ?? 'example.com')));

        return 'admin@' . $domain;
    }

    /**
     * Extract service configurable options into an associative map.
     *
     * @param stdClass $service
     * @return array<string, mixed>
     */
    private function extractServiceConfigOptions($service): array
    {
        $map = [];
        if (!empty($service->options) && is_array($service->options)) {
            foreach ($service->options as $opt) {
                $name = (string) ($opt->option_name ?? '');
                if ($name !== '') {
                    $map[$name] = $opt->value ?? ($opt->qty ?? '');
                }
            }
        }

        return $map;
    }

    /**
     * Resolve ioPanel package name (with optional Configurable Option `package` override).
     *
     * @param stdClass $package
     * @param array<string, mixed> $vars
     */
    private function resolvePackageName($package, array $vars): string
    {
        $configOptions = is_array($vars['configoptions'] ?? null) ? $vars['configoptions'] : [];
        foreach ($configOptions as $key => $val) {
            if (strcasecmp((string) $key, 'package') === 0 && trim((string) $val) !== '') {
                return trim((string) $val);
            }
        }

        $pkg = trim((string) ($package->meta->package ?? ''));

        return $pkg !== '' ? $pkg : 'default';
    }

    /**
     * Resolve SSH shell setting (returns '/bin/bash', '/bin/false', or null for server default).
     *
     * @param stdClass $package
     * @param array<string, mixed> $vars
     */
    private function resolveShellOption($package, array $vars): ?string
    {
        $configOptions = is_array($vars['configoptions'] ?? null) ? $vars['configoptions'] : [];
        foreach ($configOptions as $key => $val) {
            if (in_array(strtolower((string) $key), ['ssh', 'ssh_access', 'shell', 'shell_access'], true)) {
                $v = strtolower(trim((string) $val));
                if (in_array($v, ['1', 'yes', 'on', 'true', 'enabled', '/bin/bash'], true)) {
                    return '/bin/bash';
                }
                if (in_array($v, ['0', 'no', 'off', 'false', 'disabled', '/bin/false'], true)) {
                    return '/bin/false';
                }
            }
        }

        $opt = trim((string) ($package->meta->shell ?? 'default'));

        return in_array($opt, ['/bin/bash', '/bin/false'], true) ? $opt : null;
    }

    /**
     * Resolve boolean package option with configurable option override.
     *
     * @param stdClass $package
     * @param array<string, mixed> $vars
     */
    private function resolveBoolPackageOption($package, array $vars, string $metaKey, string $configKey, bool $default): bool
    {
        $configOptions = is_array($vars['configoptions'] ?? null) ? $vars['configoptions'] : [];
        foreach ($configOptions as $key => $val) {
            if (strcasecmp((string) $key, $configKey) === 0) {
                return $this->isTruthy($val, $default);
            }
        }

        if (isset($package->meta->{$metaKey})) {
            return $this->isTruthy($package->meta->{$metaKey}, $default);
        }

        return $default;
    }

    /**
     * Resolve dedicated IPv4 assignment mode.
     *
     * @param stdClass $package
     * @param array<string, mixed> $vars
     */
    private function resolveDedicatedIpMode($package, array $vars): string
    {
        $configOptions = is_array($vars['configoptions'] ?? null) ? $vars['configoptions'] : [];
        foreach ($configOptions as $key => $val) {
            if (in_array(strtolower((string) $key), ['dedicated_ip', 'dedicated_ipv4'], true)) {
                if ($this->isTruthy($val, false)) {
                    return 'auto';
                }
            }
        }

        return ((string) ($package->meta->dedicated_ip ?? 'shared') === 'auto') ? 'auto' : 'shared';
    }

    /**
     * Find an unused dedicated IPv4 address on the ioPanel server.
     */
    private function findAvailableIpv4(IopanelApi $api): ?string
    {
        try {
            foreach ($api->getIpUsage() as $ip) {
                if (
                    strtoupper((string) ($ip['family'] ?? '')) === 'IPV4'
                    && strtolower((string) ($ip['ip_type'] ?? '')) === 'available'
                    && empty($ip['is_shared'])
                ) {
                    $addr = (string) ($ip['public_address'] ?? ($ip['address'] ?? ''));
                    if ($addr !== '' && filter_var($addr, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                        return $addr;
                    }
                }
            }
        } catch (\Throwable $ignored) {
            // Reseller token or unavailable endpoint
        }

        return null;
    }

    /**
     * Update a single Blesta service field directly (e.g., after client password change or IP update).
     *
     * @param int|string $serviceId
     */
    private function updateServiceField($serviceId, string $key, string $value, bool $encrypted): void
    {
        try {
            Loader::loadModels($this, ['Services']);
            $this->Services->editField((int) $serviceId, [
                'key' => $key,
                'value' => $value,
                'encrypted' => $encrypted ? 1 : 0,
            ]);
        } catch (\Throwable $ignored) {
            // Non-fatal
        }
    }

    /**
     * Update cached account count on a module row after add/cancel.
     *
     * @param stdClass $moduleRow
     */
    private function adjustServerAccountCount($moduleRow, int $delta): void
    {
        try {
            if (!isset($this->ModuleManager)) {
                Loader::loadModels($this, ['ModuleManager']);
            }
            $current = max(0, (int) ($moduleRow->meta->account_count ?? 0) + $delta);
            $meta = [];
            foreach ((array) $moduleRow->meta as $k => $v) {
                $meta[] = [
                    'key' => $k,
                    'value' => $k === 'account_count' ? (string) $current : $v,
                    'encrypted' => in_array($k, ['api_token', 'password'], true) ? 1 : 0,
                ];
            }
            $this->ModuleManager->editRow((int) $moduleRow->id, $meta);
        } catch (\Throwable $ignored) {
            // Non-fatal
        }
    }

    /**
     * Normalize username to ioPanel v2.0.0 rules (3-12 lowercase alphanumeric, starts with letter).
     */
    private function normalizeUsername(string $rawUsername, string $domain, string $prefix = ''): string
    {
        $cleanPrefix = substr((string) preg_replace('/[^a-z0-9]/', '', strtolower($prefix)), 0, 4);
        $cleanUser = (string) preg_replace('/[^a-z0-9]/', '', strtolower($rawUsername));

        if ($cleanUser === '') {
            $domainLabel = explode('.', strtolower($domain))[0] ?? 'user';
            $cleanUser = (string) preg_replace('/[^a-z0-9]/', '', $domainLabel);
        }

        if ($cleanPrefix !== '' && strpos($cleanUser, $cleanPrefix) !== 0) {
            $cleanUser = $cleanPrefix . $cleanUser;
        }

        if ($cleanUser === '' || !ctype_alpha($cleanUser[0])) {
            $cleanUser = 'u' . $cleanUser;
        }

        $cleanUser = substr($cleanUser, 0, 12);

        while (strlen($cleanUser) < 3) {
            $cleanUser .= (string) random_int(0, 9);
        }

        return $cleanUser;
    }

    /**
     * Validate password against ioPanel v2.0.0 rules (8-128 chars, no \n \r \0 :).
     */
    private function validatePasswordFormat(string $password): ?string
    {
        $len = strlen($password);
        if ($len < 8 || $len > 128 || preg_match('/[\n\r\0:]/', $password)) {
            return Language::_('Iopanel.!error.iopanel_password.valid', true);
        }

        return null;
    }

    /**
     * Ensure password is valid for ioPanel v2.0.0, generating a strong 16-char password if blank/invalid.
     */
    private function ensureValidPassword(string $password): string
    {
        if ($password !== '' && $this->validatePasswordFormat($password) === null) {
            return $password;
        }

        $alphabet = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*_-';
        $maxIdx = strlen($alphabet) - 1;
        $generated = '';
        for ($i = 0; $i < 16; $i++) {
            $generated .= $alphabet[random_int(0, $maxIdx)];
        }

        return $generated;
    }

    /**
     * Build structured resource quota rows from ioPanel statistics payload.
     *
     * @param array<string, mixed> $stats
     * @return array<int, array<string, mixed>>
     */
    private function buildQuotaList(array $stats): array
    {
        if (empty($stats)) {
            return [];
        }

        $fmtLimit = static function ($val): string {
            $s = trim((string) $val);

            return ($s === '' || strcasecmp($s, 'unlimited') === 0) ? 'Unlimited' : $s;
        };

        return [
            ['label' => 'Addon Domains', 'used' => (int) ($stats['addon_domains_count'] ?? 0), 'limit' => $fmtLimit($stats['addon_domains_limit'] ?? 'unlimited')],
            ['label' => 'Subdomains', 'used' => (int) ($stats['subdomains_count'] ?? 0), 'limit' => $fmtLimit($stats['subdomains_limit'] ?? 'unlimited')],
            ['label' => 'Alias Domains', 'used' => (int) ($stats['alias_domains_count'] ?? 0), 'limit' => $fmtLimit($stats['alias_domains_limit'] ?? 'unlimited')],
            ['label' => 'Email Accounts', 'used' => (int) ($stats['email_accounts_count'] ?? 0), 'limit' => $fmtLimit($stats['email_accounts_limit'] ?? 'unlimited')],
            ['label' => 'MySQL Databases', 'used' => (int) ($stats['mysql_databases_count'] ?? 0), 'limit' => $fmtLimit($stats['mysql_databases_limit'] ?? 'unlimited')],
            ['label' => 'MySQL Users', 'used' => (int) ($stats['mysql_users_count'] ?? 0), 'limit' => $fmtLimit($stats['mysql_users_limit'] ?? 'unlimited')],
            ['label' => 'FTP Accounts', 'used' => (int) ($stats['ftp_accounts_count'] ?? 0), 'limit' => $fmtLimit($stats['ftp_accounts_limit'] ?? 'unlimited')],
            ['label' => 'Node.js Apps', 'used' => (int) ($stats['nodejs_apps_count'] ?? 0), 'limit' => $fmtLimit($stats['nodejs_apps_limit'] ?? 'unlimited')],
        ];
    }

    /**
     * Convert truthy string/bool values cleanly.
     *
     * @param mixed $val
     */
    private function isTruthy($val, bool $default = false): bool
    {
        if (is_bool($val)) {
            return $val;
        }
        $norm = strtolower(trim((string) $val));
        if (in_array($norm, ['1', 'true', 'yes', 'on', 'enabled'], true)) {
            return true;
        }
        if (in_array($norm, ['0', 'false', 'no', 'off', 'disabled', ''], true)) {
            return false;
        }

        return $default;
    }

    /**
     * Format bytes for package dropdown labels.
     */
    private function formatBytes(float $bytes): string
    {
        if ($bytes <= 0) {
            return '0 MB';
        }
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $pow = min(count($units) - 1, (int) floor(log($bytes, 1024)));
        $val = $bytes / (1024 ** $pow);

        return round($val, $val >= 10 ? 0 : 1) . ' ' . $units[$pow];
    }

    /**
     * Issue an external HTTP 302 redirect for SSO and exit cleanly.
     */
    private function redirectExternal(string $url): void
    {
        if (!preg_match('#^https?://#i', $url)) {
            throw new RuntimeException('Invalid redirect URL.');
        }

        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
        header('Location: ' . $url, true, 302);
        exit;
    }
}
