<?php

namespace Tests\Feature\Auth;

use App\Models\Country;
use App\Models\User;
use Tests\TestCase;

class LoginAgainTest extends TestCase
{
    public function test_practitioner_can_log_back_in_with_the_email_they_registered_with(): void
    {
        $pk = Country::query()->where('iso2', 'PK')->firstOrFail();
        $this->post('/register', [
            'role' => 'practitioner', 'name' => 'Dr Amna Test', 'email' => 'Amna.Test@Gmail.com ',
            'password' => 'secret123', 'password_confirmation' => 'secret123', 'gender' => 'female',
            'country_id' => $pk->id, 'terms' => '1',
        ])->assertRedirect();
        $user = User::query()->where('email', 'amna.test@gmail.com')->firstOrFail();
        $user->markEmailAsVerified();
        $this->post('/logout');
        $this->assertGuest();

        foreach (['amna.test@gmail.com', 'Amna.Test@gmail.com', ' amna.test@gmail.com '] as $email) {
            $this->post('/login', ['email' => $email, 'password' => 'secret123'])->assertSessionHasNoErrors();
            $this->assertAuthenticatedAs($user);
            $this->post('/logout');
        }
    }
}
