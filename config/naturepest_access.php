<?php

$permissions = [
    'clients.view' => 'View clients and service sites',
    'clients.create' => 'Create clients',
    'clients.update' => 'Update clients',
    'clients.archive' => 'Archive clients',
    'clients.sites.create' => 'Create service sites',
    'clients.sites.update' => 'Update service sites',
    'clients.sites.archive' => 'Archive service sites',
    'appointments.view' => 'View appointments',
    'appointments.create' => 'Schedule appointments',
    'appointments.update' => 'Update appointments',
    'appointments.dispatch' => 'Dispatch and change visit status',
    'appointments.cancel' => 'Cancel appointments',
    'inventory.view' => 'View inventory',
    'inventory.products.create' => 'Create inventory products',
    'inventory.products.update' => 'Update inventory products',
    'inventory.locations.create' => 'Create stock locations',
    'inventory.receive' => 'Receive stock',
    'inventory.cost.view' => 'View inventory costs',
    'inventory.barcodes.lookup' => 'Look up barcode evidence',
    'equipment.view' => 'View equipment',
    'equipment.create' => 'Create equipment assets',
    'equipment.update' => 'Update equipment asset details',
    'equipment.assign' => 'Assign equipment custody',
    'equipment.maintain' => 'Record equipment maintenance',
    'equipment.cost.view' => 'View equipment service costs',
    'equipment.correct' => 'Correct the latest equipment custody event',
    'team.view' => 'View staff',
    'team.create' => 'Create staff accounts',
    'team.roles.manage' => 'Manage staff roles and branch access',
    'activity.view' => 'View organization activity and audit events',
    'finance.view' => 'View finance',
    'finance.invoices.manage' => 'Manage invoices',
    'finance.payments.manage' => 'Manage payments',
    'finance.expenses.manage' => 'Manage expenses',
    'reports.view' => 'View reports and audit evidence',
    'reports.export' => 'Export reports and audit evidence',
];

return [
    'permissions' => $permissions,
    'roles' => [
        'organization_admin' => ['label' => 'Administrator', 'permissions' => ['*']],
        'branch_manager' => ['label' => 'Branch manager', 'permissions' => array_values(array_diff(array_keys($permissions), [
            'team.create', 'team.roles.manage', 'activity.view', 'equipment.correct',
        ]))],
        'dispatcher' => ['label' => 'Dispatcher', 'permissions' => [
            'clients.view', 'appointments.view', 'appointments.create', 'appointments.update',
            'appointments.dispatch', 'appointments.cancel', 'equipment.view',
        ]],
        'inventory_storekeeper' => ['label' => 'Inventory storekeeper', 'permissions' => [
            'inventory.view', 'inventory.products.create', 'inventory.products.update',
            'inventory.locations.create', 'inventory.receive', 'inventory.cost.view',
            'inventory.barcodes.lookup', 'equipment.view', 'equipment.create',
            'equipment.update', 'equipment.assign', 'equipment.maintain',
            'equipment.cost.view', 'reports.view',
        ]],
        'technician' => ['label' => 'Technician', 'permissions' => [
            'appointments.view', 'appointments.dispatch', 'inventory.barcodes.lookup', 'equipment.view',
        ]],
        'sales' => ['label' => 'Sales / CRM', 'permissions' => [
            'clients.view', 'clients.create', 'clients.update', 'clients.sites.create',
            'clients.sites.update', 'appointments.view', 'appointments.create',
        ]],
        'accountant' => ['label' => 'Accountant', 'permissions' => [
            'clients.view', 'appointments.view', 'finance.view', 'finance.invoices.manage',
            'finance.payments.manage', 'finance.expenses.manage', 'reports.view', 'reports.export',
        ]],
        'auditor' => ['label' => 'Read-only auditor', 'permissions' => [
            'clients.view', 'appointments.view', 'inventory.view', 'equipment.view',
            'finance.view', 'reports.view', 'reports.export', 'activity.view',
        ]],
    ],
];
