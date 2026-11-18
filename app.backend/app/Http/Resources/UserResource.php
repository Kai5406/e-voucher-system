<?php

namespace App\Http\Resources;

use App\Support\PermissionsCatalog;
use App\Support\Tenancy\Tenancy;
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
            'phone' => $this->phone,
            'user_type' => $this->user_type,
            // Surfaced so an administrator can see at a glance whether a
            // dealer has claimed a handset yet, and so the app can tell a
            // returning user which device it thinks it is.
            'device_bound' => $this->device_id !== null,
            'device_bound_at' => $this->device_bound_at,
            // The handset locks itself to this and re-reads it on every
            // refresh, so a change on the console reaches the field.
            'working_district_id' => $this->working_district_id,
            'working_district' => $this->working_district_id === null ? null : [
                'id' => $this->working_district_id,
                'name' => $this->workingDistrict?->name,
            ],
            // Roles and permissions are those of the office being worked in.
            'roles' => $this->getRoleNames(),
            'role' => $this->getRoleNames()->first(),
            'permissions' => $permissions,
            // The office being worked in (null until one is chosen), and every
            // office this person can choose. Two or more means the picker.
            'office' => OfficeResource::make(Tenancy::tenant()),
            'offices' => OfficeResource::collection($this->tenants()->where('is_active', true)->orderBy('name')->get()),
        ];
    }
}
