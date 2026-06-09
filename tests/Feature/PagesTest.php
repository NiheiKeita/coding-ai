<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Repository;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_chat_index_renders(): void
    {
        $conversation = Conversation::create(['title' => 'テスト']);

        $this->actingAs(User::factory()->create())
            ->get("/chat/{$conversation->id}")
            ->assertOk();
    }

    public function test_repositories_index_renders(): void
    {
        Repository::create([
            'name' => 'app-server',
            'git_url' => 'git@github.com:example/app-server.git',
            'default_branch' => 'main',
            'description' => 'バックエンドAPI',
        ]);

        $this->actingAs(User::factory()->create())
            ->get('/repositories')
            ->assertOk();
    }

    public function test_can_register_a_repository(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/repositories', [
                'name' => 'new-repo',
                'git_url' => 'git@github.com:example/new-repo.git',
                'default_branch' => 'main',
                'description' => '新規',
            ])
            ->assertRedirect('/repositories');

        $this->assertDatabaseHas('repositories', ['name' => 'new-repo']);
    }

    public function test_guest_is_redirected_from_chat(): void
    {
        $this->get('/chat')->assertRedirect('/login');
    }
}
