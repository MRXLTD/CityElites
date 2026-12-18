<?php

namespace Tests\Feature\Api;

use App\Mail\SupportReplyMail;
use App\Mail\SupportRequestMail;
use App\Models\ContactMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** Me → Support: the request reaches admin and the support inbox; the reply goes out branded from the support address. */
class SupportApiTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    public function test_a_member_asks_for_help_and_the_admin_replies_by_email(): void
    {
        Mail::fake();
        config(['app.support_email' => 'help@club.test']);
        $creator = $this->makeInfluencer();

        $this->postJson('/api/v1/support', ['message' => 'My card will not open.'])->assertUnauthorized();
        Sanctum::actingAs($creator->user);
        $this->postJson('/api/v1/support', ['message' => 'Short'])->assertStatus(422);
        $this->postJson('/api/v1/support', ['message' => 'My card will not open on my phone.'])->assertCreated();

        $m = ContactMessage::query()->sole();
        $this->assertSame(['support', $creator->user->id, $creator->user->email], [$m->topic, $m->user_id, $m->email]);
        Mail::assertSent(SupportRequestMail::class, fn ($mail) => $mail->hasTo('help@club.test') && $mail->hasReplyTo($creator->user->email));

        $admin = $this->makeUser('admin');
        $this->actingAs($admin)->get(route('admin.contact.show', $m))->assertOk()->assertSee('Support (app)')->assertSee('Send reply');
        $this->actingAs($admin)->post(route('admin.contact.reply', $m), ['reply' => 'Try updating the app, then open it again.'])->assertSessionHas('admin_success');

        $this->assertNotNull($m->fresh()->replied_at);
        Mail::assertSent(SupportReplyMail::class, function (SupportReplyMail $mail) use ($creator) {
            $html = $mail->render();

            return $mail->hasTo($creator->user->email) && $mail->hasFrom('help@club.test')
                && str_contains($html, 'Try updating the app') && str_contains($html, 'My card will not open on my phone.');
        });
    }
}
