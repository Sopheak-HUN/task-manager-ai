<?php

namespace Database\Seeders;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        $user = User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        Project::factory(3)
            ->for($user)
            ->create()
            ->each(function (Project $project): void {
                // One of each status plus random extras, so every filter tab has rows.
                Task::factory()->for($project)->todo()->create();
                Task::factory()->for($project)->inProgress()->create();
                Task::factory()->for($project)->done()->create();
                Task::factory()->for($project)->overdue()->create();
                Task::factory(fake()->numberBetween(1, 4))->for($project)->create();
            });
    }
}
