<?php

namespace Tests\Feature\MultiAdmin;

use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganizationManagementTest extends TestCase
{
    use Concerns, RefreshDatabase;

    public function test_admin_creates_searches_and_edits_organizations(): void
    {
        $this->actingAs($this->admin());
        $this->post(route('admin.organizations.store'), [
            'name' => 'Fictional Water Supply Authority', 'name_bn' => 'কাল্পনিক পানি সরবরাহ কর্তৃপক্ষ', 'type' => 'utility',
            'division' => 'Khulna', 'district' => 'Khulna', 'contact_email' => 'desk@example.test', 'is_active' => '1',
        ])->assertRedirect(route('admin.organizations.index'));
        $organization = Organization::query()->sole();
        $this->assertTrue($organization->is_active);

        $this->get(route('admin.organizations.index', ['search' => 'Water']))->assertOk()->assertSee('Fictional Water Supply Authority');
        $this->get(route('admin.organizations.index', ['search' => 'Nothing']))->assertOk()->assertDontSee('Fictional Water Supply Authority');

        $this->put(route('admin.organizations.update', $organization), [
            'name' => 'Fictional Water Authority', 'type' => 'utility', 'version' => 1, 'is_active' => '1',
        ])->assertSessionHasNoErrors();
        $this->assertSame('Fictional Water Authority', $organization->fresh()->name);

        // Stale edit from an older tab.
        $this->put(route('admin.organizations.update', $organization), [
            'name' => 'Old Tab Name', 'type' => 'utility', 'version' => 1,
        ])->assertSessionHasErrors('name');
        $this->assertSame('Fictional Water Authority', $organization->fresh()->name);
    }

    public function test_bangla_interface_and_validation(): void
    {
        $this->actingAs($this->admin())->withSession(['locale' => 'bn']);
        $this->get(route('admin.organizations.index'))->assertOk()->assertSee('সংস্থাসমূহ');
        $this->post(route('admin.organizations.store'), ['name' => 'x', 'type' => 'bogus'])->assertSessionHasErrors(['name', 'type']);
    }

    public function test_citizens_and_guests_cannot_manage_organizations(): void
    {
        $this->get(route('admin.organizations.index'))->assertRedirect(route('login'));
        $this->actingAs($this->citizen())->get(route('admin.organizations.index'))->assertForbidden();
        $this->post(route('admin.organizations.store'), ['name' => 'Forbidden Org', 'type' => 'other'])->assertForbidden();
        $this->assertSame(0, Organization::query()->count());
    }
}
