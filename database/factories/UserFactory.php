<?php

namespace Database\Factories;

use App\Enums\RoleName;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected $model = User::class;

    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'username' => Str::lower(Str::random(10)),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => 'password',
            'phone' => '+628'.fake()->numerify('##########'),
            'is_active' => true,
            'remember_token' => Str::random(10),
        ];
    }

    public function role(RoleName $role): static
    {
        return $this->state(fn (array $attributes) => [
            'role_id' => Role::query()->firstOrCreate(
                ['name' => $role->value],
                ['label' => $role->label()],
            )->id,
        ]);
    }

    public function superAdmin(): static
    {
        return $this->role(RoleName::SuperAdmin);
    }

    public function admin(): static
    {
        return $this->role(RoleName::Admin);
    }

    public function staff(): static
    {
        return $this->role(RoleName::Staff);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => ['email_verified_at' => null]);
    }
}
