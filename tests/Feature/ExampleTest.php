<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_sends_guests_on_to_login()
    {
        $this->get(route('home'))->assertRedirect('/dashboard');
        $this->get('/dashboard')->assertRedirect(route('login'));
    }

    public function test_home_sends_signed_in_users_to_the_dashboard()
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('home'))->assertRedirect('/dashboard');
        // Without a manager role, the dashboard sends them on to the employee app.
        $this->actingAs($user)->get('/dashboard')->assertRedirect('/app');
    }
}
