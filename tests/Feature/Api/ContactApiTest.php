<?php

namespace Tests\Feature\Api;

use App\Models\ContactMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\BuildsMarketplace;
use Tests\TestCase;

/** The public Contact page: sending, spam trap, throttle, and the admin inbox. */
class ContactApiTest extends TestCase
{
    use BuildsMarketplace;
    use RefreshDatabase;

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Ana Silva',
            'email' => '  Ana@Example.com ',
            'topic' => 'brand',
            'company' => 'Casa Ana',
            'message' => 'We run a rooftop bar in Lisbon and would love to host creators.',
        ], $overrides);
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['account_type' => 'admin']);
        $admin->forceFill(['account_status' => 2])->save();

        return $admin;
    }

    public function test_a_guest_can_send_a_message(): void
    {
        $this->postJson('/api/v1/contact', $this->payload())->assertStatus(202)->assertJson(['status' => 'received']);

        $m = ContactMessage::query()->sole();
        $this->assertSame('ana@example.com', $m->email);
        $this->assertSame('brand', $m->topic);
        $this->assertSame('Casa Ana', $m->company);
        $this->assertNull($m->user_id);
        $this->assertNull($m->read_at);
    }

    public function test_a_signed_in_member_is_linked(): void
    {
        $creator = $this->makeInfluencer();
        $this->actingAs($creator->user)->postJson('/api/v1/contact', $this->payload(['topic' => 'creator']))->assertStatus(202);

        $this->assertSame($creator->user->id, ContactMessage::query()->sole()->user_id);
    }

    public function test_it_validates(): void
    {
        $this->postJson('/api/v1/contact', $this->payload(['email' => 'nope', 'topic' => 'sales', 'message' => 'hi']))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'topic', 'message']);
        $this->assertSame(0, ContactMessage::query()->count());
    }

    public function test_the_hidden_field_keeps_nothing_but_answers_the_same(): void
    {
        $this->postJson('/api/v1/contact', $this->payload(['website' => 'http://spam.example']))->assertStatus(202);
        $this->assertSame(0, ContactMessage::query()->count());
    }

    public function test_it_is_throttled_per_address(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/contact', $this->payload())->assertStatus(202);
        }
        $this->postJson('/api/v1/contact', $this->payload())->assertStatus(429);
    }

    public function test_admin_reads_marks_and_deletes(): void
    {
        $this->postJson('/api/v1/contact', $this->payload());
        $m = ContactMessage::query()->sole();
        $admin = $this->admin();

        $this->actingAs($admin)->get(route('admin.inbox.index'))->assertOk()->assertSee('Ana Silva')->assertSee('Website');
        $this->actingAs($admin)->get(route('admin.contact.show', $m))->assertOk()->assertSee('rooftop bar');
        $this->assertNotNull($m->fresh()->read_at);

        // Opened is not answered: it waits until somebody answers it or puts it away.
        $this->actingAs($admin)->get(route('admin.inbox.index'))->assertOk()->assertSee('Ana Silva');
        $this->actingAs($admin)->post(route('admin.contact.done', $m), ['done' => 1])->assertRedirect();
        $this->actingAs($admin)->get(route('admin.inbox.index'))->assertOk()->assertDontSee('Ana Silva');
        $this->actingAs($admin)->get(route('admin.inbox.index', ['filter' => 'all']))->assertOk()->assertSee('Ana Silva');
        $this->actingAs($admin)->post(route('admin.contact.done', $m), ['done' => 0])->assertRedirect();
        $this->assertNull($m->fresh()->closed_at);

        $this->actingAs($admin)->delete(route('admin.contact.destroy', $m))->assertRedirect(route('admin.inbox.index'));
        $this->assertSame(0, ContactMessage::query()->count());
    }

    public function test_members_cannot_see_the_admin_inbox(): void
    {
        $this->postJson('/api/v1/contact', $this->payload());
        $creator = $this->makeInfluencer();
        $this->actingAs($creator->user)->get(route('admin.inbox.index'))->assertRedirect('/admin');
    }

    public function test_the_public_pages_are_served_and_reserved(): void
    {
        foreach (['/how-it-works', '/download', '/about', '/contact'] as $path) {
            $this->get($path)->assertOk();
        }
        foreach (['how-it-works', 'download', 'about', 'contact'] as $name) {
            $this->assertContains($name, User::reservedUsernames());
        }
    }
}
