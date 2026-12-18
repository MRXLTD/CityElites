<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** An admin changes their own email (code to the new address) and password. */
class AdminOwnAccountTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private function admin(): User
    {
        return $this->makeUser('admin', ['email' => 'boss@club.test', 'password' => Hash::make('the old password')]);
    }

    public function test_email_changes_only_with_the_code_sent_to_the_new_address(): void
    {
        Mail::fake();
        $admin = $this->admin();
        User::factory()->create(['email' => 'Taken@Club.test']);

        $this->actingAs($admin)->post(route('admin.security.email'), ['email' => 'new@club.test', 'current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->actingAs($admin)->post(route('admin.security.email'), ['email' => 'taken@club.test', 'current_password' => 'the old password'])->assertSessionHasErrors('email');
        $this->actingAs($admin)->post(route('admin.security.email'), ['email' => 'New@Club.test', 'current_password' => 'the old password'])->assertSessionHas('admin_success');
        $this->assertSame(['boss@club.test', 'new@club.test'], [$admin->fresh()->email, $admin->fresh()->pending_email]);
        $this->actingAs($admin)->get(route('admin.security.index'))->assertOk()->assertSee('Code sent to new@club.test');

        $this->actingAs($admin)->post(route('admin.security.email.confirm'), ['code' => '0000'])->assertSessionHasErrors('code');
        $this->assertSame('boss@club.test', $admin->fresh()->email);

        // The code itself is only in the email: set a known one.
        $admin->emailChangeOtps()->latest('id')->first()->update(['code_hash' => Hash::make('4321'), 'attempts' => 0]);
        $this->actingAs($admin)->post(route('admin.security.email.confirm'), ['code' => '4321'])->assertSessionHas('admin_success');
        $this->assertSame(['new@club.test', null], [$admin->fresh()->email, $admin->fresh()->pending_email]);
    }

    public function test_password_changes_with_the_current_one_and_signs_other_devices_out(): void
    {
        $admin = $this->admin();
        $admin->createToken('phone');

        $this->actingAs($admin)->post(route('admin.security.password'), ['current_password' => 'wrong', 'password' => 'a brand new password', 'password_confirmation' => 'a brand new password'])
            ->assertSessionHasErrorsIn('password', 'current_password');
        $this->actingAs($admin)->post(route('admin.security.password'), ['current_password' => 'the old password', 'password' => 'short', 'password_confirmation' => 'short'])
            ->assertSessionHasErrorsIn('password', 'password');
        $this->assertTrue(Hash::check('the old password', $admin->fresh()->password));

        $this->actingAs($admin)->post(route('admin.security.password'), ['current_password' => 'the old password', 'password' => 'a brand new password', 'password_confirmation' => 'a brand new password'])
            ->assertSessionHas('admin_success');
        $this->assertTrue(Hash::check('a brand new password', $admin->fresh()->password));
        $this->assertSame(0, $admin->tokens()->count());

        // The log never holds either password.
        $this->assertStringNotContainsString('brand new', (string) DB::table('admin_actions')->pluck('details')->implode(' '));
        $this->assertStringNotContainsString('old password', (string) DB::table('admin_actions')->pluck('details')->implode(' '));
    }
}
