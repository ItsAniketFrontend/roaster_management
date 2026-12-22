<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Fortify\Features;
use Tests\TestCase;

/**
 * Public sign-up is turned off: only the Super admin adds people.
 */
class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_feature_is_disabled()
    {
        $this->assertFalse(Features::enabled(Features::registration()));
    }

    public function test_registration_screen_is_not_available()
    {
        $this->get('/register')->assertNotFound();
    }

    public function test_nobody_can_register_by_posting_the_form()
    {
        $response = $this->post('/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertNotFound();
        $this->assertGuest();
        $this->assertSame(0, User::count());
    }
}
