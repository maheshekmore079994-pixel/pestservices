<?php

namespace App\Http\Controllers;

use App\Http\Requests\OrganizationSetupRequest;
use App\Models\AuditEvent;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class OrganizationSetupController extends Controller
{
    public function create(Request $request): Response|RedirectResponse
    {
        if ($request->user()->organizations()->exists()) {
            return to_route('dashboard');
        }

        return Inertia::render('organization/setup', [
            'locales' => config('naturepest.locales'),
            'defaults' => [
                'timezone' => 'Asia/Kolkata',
                'currency' => 'INR',
                'defaultLocale' => $request->user()->locale,
            ],
        ]);
    }

    public function store(OrganizationSetupRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $user = $request->user();

        DB::transaction(function () use ($validated, $user): void {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);

            abort_if($lockedUser->organizations()->exists(), 403, 'A workspace has already been created for this account.');

            $slugBase = Str::slug($validated['name']) ?: 'organization';
            $slug = $slugBase;
            $suffix = 2;

            while (Organization::query()->where('slug', $slug)->exists()) {
                $slug = $slugBase.'-'.$suffix;
                $suffix++;
            }

            $organization = Organization::create([
                'name' => $validated['name'],
                'legal_name' => $validated['legal_name'] ?? null,
                'slug' => $slug,
                'timezone' => $validated['timezone'],
                'currency' => $validated['currency'],
                'default_locale' => $validated['default_locale'],
            ]);

            $branch = $organization->branches()->create([
                'name' => $validated['branch_name'],
                'code' => Str::upper($validated['branch_code']),
                'timezone' => $validated['timezone'],
                'is_active' => true,
            ]);

            $organization->users()->attach($lockedUser->id, [
                'role' => 'owner',
                'permissions' => json_encode(['*'], JSON_THROW_ON_ERROR),
                'joined_at' => now(),
            ]);
            $branch->users()->attach($lockedUser->id, [
                'role' => 'branch_manager',
                'permissions' => json_encode(['*'], JSON_THROW_ON_ERROR),
            ]);

            $lockedUser->forceFill([
                'current_organization_id' => $organization->id,
                'preferred_timezone' => $validated['timezone'],
                'locale' => $validated['default_locale'],
            ])->save();

            AuditEvent::create([
                'organization_id' => $organization->id,
                'branch_id' => $branch->id,
                'actor_id' => $lockedUser->id,
                'action' => 'organization.created',
                'auditable_type' => Organization::class,
                'auditable_id' => $organization->id,
                'source' => 'web',
                'request_id' => request()->header('X-Request-Id'),
                'metadata' => [
                    'organization_name' => $organization->name,
                    'branch_code' => $branch->code,
                ],
            ]);
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Workspace created. You can now add clients and service sites.',
        ]);

        return to_route('dashboard');
    }
}
