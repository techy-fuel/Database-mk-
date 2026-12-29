<?php

namespace Tests\Feature;

use Tests\TestCase;

class LocaleTest extends TestCase
{
    public function test_english_is_the_default_and_urdu_switches_direction(): void
    {
        $this->get('/login')->assertSee('<html lang="en" dir="ltr">', false);
        $this->post('/locale', ['locale' => 'ur']);
        $this->get('/login')->assertSee('<html lang="ur" dir="rtl">', false);
        $this->post('/locale', ['locale' => 'xx'])->assertSessionHasErrors('locale');
    }

    public function test_choice_is_remembered_on_the_account_and_translates_server_messages(): void
    {
        $user = $this->departmentUser();
        $this->actingAs($user)->post('/locale', ['locale' => 'ur']);
        $this->assertSame('ur', $user->refresh()->locale);
        $this->put('/account', [])->assertSessionHasErrors(['name' => 'نام ضروری ہے۔']);
    }

    public function test_security_headers_are_sent(): void
    {
        $response = $this->get('/login');
        $response->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString("default-src 'self'", $response->headers->get('Content-Security-Policy'));
    }
}
