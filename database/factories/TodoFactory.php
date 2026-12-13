<?php

namespace Database\Factories;

use App\Models\Todo;
use App\Models\User;
use App\TodoCategory;
use App\TodoPriority;
use App\TodoStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Todo>
 */
class TodoFactory extends Factory
{
    protected $model = Todo::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'created_by' => User::factory(),
            'assigned_to' => null,
            'title' => fake()->sentence(4),
            'description' => fake()->optional()->paragraph(),
            'category' => fake()->randomElement(TodoCategory::cases()),
            'priority' => fake()->randomElement(TodoPriority::cases()),
            'status' => TodoStatus::Pending,
            'is_favorite' => false,
            'due_date' => fake()->optional()->dateTimeBetween('now', '+2 weeks'),
        ];
    }

    public function completed(): static
    {
        return $this->state(fn (): array => ['status' => TodoStatus::Completed, 'completed_at' => now()]);
    }

    public function favorite(): static
    {
        return $this->state(fn (): array => ['is_favorite' => true]);
    }

    public function assignedTo(User $user): static
    {
        return $this->state(fn (): array => ['assigned_to' => $user->id]);
    }
}
