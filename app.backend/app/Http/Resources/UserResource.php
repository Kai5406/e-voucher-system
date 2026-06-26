<?php

namespace App\Http\Resources;

use App\Support\PermissionsCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * The super-role (`admin`) is granted every ability via `Gate::before` on
     * the backend without DB grants. We mirror that here so the frontend
     * `can()` helper returns true for any permission — otherwise the UI would
     * hide buttons and nav items for admin despite them passing every API
     * check.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isSuper = $this->hasRole(PermissionsCatalog::SUPER_ROLE);

        $permissions = $isSuper
            ? app(PermissionsCatalog::class)->allPermissions()
            : $this->getAllPermissions()->pluck('name')->values()->all();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'user_type' => $this->user_type,
            'roles' => $this->getRoleNames(),
            'role' => $this->getRoleNames()->first(),
            'permissions' => $permissions,
        ];
    }
}
