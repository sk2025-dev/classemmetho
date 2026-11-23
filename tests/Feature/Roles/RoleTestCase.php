<?php

namespace Tests\Feature\Roles;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class RoleTestCase extends BaseTestCase
{
    // N'utilise PAS RefreshDatabase - le trait TestsRoleAccess gère le schema
}