<?php

namespace Database\Factories;

use App\Models\Note;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Note>
 */
class NoteFactory extends Factory
{
    protected $model = Note::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'title' => fake()->sentence(3),
            'body' => '<p>'.fake()->paragraph().'</p>',
            'color' => fake()->randomElement(['yellow', 'pink', 'blue', 'green', 'purple']),
            'position_x' => fake()->numberBetween(0, 400),
            'position_y' => fake()->numberBetween(0, 300),
            'z_index' => 0,
            'is_pinned' => false,
        ];
    }

    public function pinned(): static
    {
        return $this->state(fn (): array => ['is_pinned' => true]);
    }
}
