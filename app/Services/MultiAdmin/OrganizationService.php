<?php

namespace App\Services\MultiAdmin;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class OrganizationService
{
    /** @param array<string, mixed> $data */
    public function create(User $admin, array $data): Organization
    {
        MultiAdminGuard::requireAdmin($admin);

        return DB::transaction(function () use ($admin, $data): Organization {
            $organization = new Organization($this->attributes($data));
            $organization->created_by = $admin->getKey();
            $organization->updated_by = $admin->getKey();
            $organization->save();

            MultiAdminGuard::audit($admin, 'organization.created', 'organization', $organization->uuid, null,
                [], ['is_active' => $organization->is_active, 'version' => 1], __('multi_admin.audit_reasons.organization_created'),
                $organization->name);

            return $organization;
        }, 3);
    }

    /** @param array<string, mixed> $data */
    public function update(User $admin, Organization $organization, array $data, int $expectedVersion): Organization
    {
        MultiAdminGuard::requireAdmin($admin);

        return DB::transaction(function () use ($admin, $organization, $data, $expectedVersion): Organization {
            $current = Organization::query()->whereKey($organization->getKey())->lockForUpdate()->firstOrFail();
            if ($current->version !== $expectedVersion) {
                throw MultiAdminGuard::stale('name');
            }

            $previousActive = $current->is_active;
            $current->fill($this->attributes($data));
            $current->updated_by = $admin->getKey();
            $current->version = $expectedVersion + 1;
            $current->save();

            $action = match (true) {
                $previousActive && ! $current->is_active => 'organization.deactivated',
                ! $previousActive && $current->is_active => 'organization.activated',
                default => 'organization.updated',
            };
            MultiAdminGuard::audit($admin, $action, 'organization', $current->uuid, null,
                ['is_active' => $previousActive, 'version' => $expectedVersion],
                ['is_active' => $current->is_active, 'version' => $current->version],
                __('multi_admin.audit_reasons.'.str_replace('organization.', 'organization_', $action)), $current->name);

            return $current;
        }, 3);
    }

    public function setActive(User $admin, Organization $organization, bool $active, int $expectedVersion): Organization
    {
        return $this->update($admin, $organization, ['is_active' => $active] + $organization->only([
            'name', 'name_bn', 'type', 'division', 'district', 'description', 'contact_email', 'contact_phone',
        ]), $expectedVersion);
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function attributes(array $data): array
    {
        $text = static fn ($value): ?string => filled($value) ? MultiAdminGuard::clean((string) $value) : null;

        return [
            'name' => MultiAdminGuard::clean((string) ($data['name'] ?? '')),
            'name_bn' => $text($data['name_bn'] ?? null),
            'type' => $data['type'] ?? 'government',
            'division' => $text($data['division'] ?? null),
            'district' => $text($data['district'] ?? null),
            'description' => $text($data['description'] ?? null),
            'contact_email' => $text($data['contact_email'] ?? null),
            'contact_phone' => $text($data['contact_phone'] ?? null),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ];
    }
}
