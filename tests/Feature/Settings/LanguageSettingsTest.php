<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LanguageSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_language_settings_are_visible_and_persist_to_the_staff_account(): void
    {
        $user = User::factory()->create(['locale' => 'en']);

        $this->actingAs($user)
            ->get(route('language.edit'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('settings/language')
                ->where('locale', 'en')
                ->has('supportedLocales'));

        $this->patch(route('preferences.locale'), ['locale' => 'mr'])
            ->assertRedirect();

        $this->assertSame('mr', $user->refresh()->locale);
    }

    public function test_unsupported_language_is_rejected(): void
    {
        $user = User::factory()->create(['locale' => 'en']);

        $this->actingAs($user)
            ->patch(route('preferences.locale'), ['locale' => 'xx'])
            ->assertSessionHasErrors('locale');

        $this->assertSame('en', $user->refresh()->locale);
    }
}
