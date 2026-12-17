<?php

namespace App\Http\Controllers;

use Illuminate\View\View;
use Spatie\Permission\Models\Role;

/**
 * Read-only view of the seeded roles and their permissions.
 * Roles/permissions are code-seeded (RoleSeeder), not editable through the UI,
 * per POS_DEVELOPMENT_PLAN.md §0.1 KISS — no dynamic permission builder for MVP.
 */
class RoleController extends Controller
{
    public function index(): View
    {
        $roles = Role::with('permissions')->orderBy('name')->get();

        return view('roles.index', compact('roles'));
    }
}
