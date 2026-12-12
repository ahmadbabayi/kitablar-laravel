<?php

declare(strict_types=1);

namespace Tests\Feature\Concerns;

use App\Models\User;

trait CreatesAdminFixtures
{
    protected int $adminSequence = 0;

    protected function adminUser(array $overrides = []): User
    {
        $sequence = ++$this->adminSequence;

        return User::factory()->admin()->create(array_merge([
            'username' => 'admin-'.$sequence,
            'email' => 'admin-'.$sequence.'@example.test',
            'password' => 'correct-horse-battery',
            'is_active' => true,
        ], $overrides));
    }

    protected function memberUser(array $overrides = []): User
    {
        $sequence = ++$this->adminSequence;

        return User::factory()->create(array_merge([
            'username' => 'member-'.$sequence,
            'email' => 'member-'.$sequence.'@example.test',
            'password' => 'correct-horse-battery',
            'role' => 'member',
            'is_active' => true,
        ], $overrides));
    }
}
