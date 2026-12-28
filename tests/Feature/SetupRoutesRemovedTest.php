<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

/** Roles are managed only through the guarded Roles screen; no web address may create or hand them out. */
class SetupRoutesRemovedTest extends TestCase
{
    public function test_role_setup_addresses_do_not_exist(): void
    {
        config(['app.key' => 'base64:' . base64_encode(str_repeat('k', 32))]);
        $this->actingAs(new User(['name' => 'Plain user']), 'web');
        foreach (['/assign-role/super_admin', '/assign-role/admin/web', '/create-role/test', '/create-role'] as $url) {
            $this->get($url)->assertNotFound();
        }
    }
}
