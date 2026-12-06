<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\OrganizationAccess;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PlannedModuleController extends Controller
{
    public function __invoke(Request $request, OrganizationAccess $access, string $module): Response
    {
        /** @var User $user */
        $user = $request->user();
        $definitions = [
            'equipment' => [
                'permission' => 'equipment.view',
                'title' => 'Equipment',
                'description' => 'Permanent asset tags, custody, condition, maintenance, and calibration.',
            ],
            'finance' => [
                'permission' => 'finance.view',
                'title' => 'Finance',
                'description' => 'Invoices, receipts, payments, expenses, settlements, and approvals.',
            ],
            'reports' => [
                'permission' => 'reports.view',
                'title' => 'Reports & audit',
                'description' => 'Traceability, variance, expiry, profitability, receivables, and evidence exports.',
            ],
        ];
        $definition = $definitions[$module] ?? null;

        abort_if($definition === null, 404);
        abort_unless($access->allows($user, $definition['permission']), 403);

        return Inertia::render('module', [
            'module' => [
                'key' => $module,
                'title' => $definition['title'],
                'description' => $definition['description'],
            ],
        ]);
    }
}
