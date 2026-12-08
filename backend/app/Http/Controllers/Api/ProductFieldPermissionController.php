<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Role;
use App\Services\AuditLogger;
use App\Services\ProductFieldAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProductFieldPermissionController extends Controller
{
    public function index(Request $request, ProductFieldAccess $fieldAccess): JsonResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $roles = Role::query()->with('permissions')->orderBy('id')->get();

        return response()->json([
            'fields' => collect($fieldAccess->definitions())->map(fn (string $label, string $key): array => ['key' => $key, 'label' => $label])->values(),
            'roles' => $roles->map(fn (Role $role): array => [
                'id' => $role->id,
                'key' => $role->key,
                'label' => $role->label,
                'fields' => $fieldAccess->editableFieldsForRole($role),
            ])->values(),
        ]);
    }

    public function update(Role $role, Request $request, ProductFieldAccess $fieldAccess, AuditLogger $audit): JsonResponse
    {
        abort_unless($request->user()->isOwner(), 403);
        $validated = $request->validate([
            'fields' => ['present', 'array'],
            'fields.*' => ['required', 'string', 'distinct', Rule::in(array_keys($fieldAccess->definitions()))],
        ]);
        $before = $fieldAccess->editableFieldsForRole($role);
        $after = array_values(array_intersect(array_keys($fieldAccess->definitions()), $validated['fields']));

        DB::transaction(function () use ($role, $after, $before, $request, $fieldAccess, $audit): void {
            $fieldAccess->replaceRoleFields($role, $after);
            if ($before !== $after) {
                $audit->record($request->user(), 'role.product_fields.updated', 'role', $role->id, [
                    'role_key' => $role->key,
                    'before' => $before,
                    'after' => $after,
                ]);
            }
        });

        $role->unsetRelation('permissions');

        return $this->index($request, $fieldAccess);
    }
}
