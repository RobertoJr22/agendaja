<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Business;
use App\Models\User;
use App\Notifications\Auth\VerifyEmail;
use App\Notifications\BookingConfirmed;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;
use Tests\TestCase;

class ProductionReadinessTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_account_gets_a_verification_email_and_must_confirm_before_setup(): void
    {
        Notification::fake();

        Volt::test('auth.register')
            ->set('type', 'business')
            ->set('name', 'Ana Costa')
            ->set('email', 'ana@exemplo.ao')
            ->set('password', 'password')
            ->set('password_confirmation', 'password')
            ->call('register')
            ->assertHasNoErrors();

        $user = User::where('email', 'ana@exemplo.ao')->sole();
        Notification::assertSentTo($user, VerifyEmail::class);

        $this->get(route('business.setup'))->assertRedirect(route('verification.notice'));
        $this->get(route('verification.notice'))->assertOk()->assertSee('Confirme o seu email');
    }

    public function test_registration_is_rate_limited(): void
    {
        foreach (range(1, 5) as $i) {
            Volt::test('auth.register')
                ->set('type', 'business')
                ->set('name', "Pessoa {$i}")
                ->set('email', "p{$i}@exemplo.ao")
                ->set('password', 'password')
                ->set('password_confirmation', 'password')
                ->call('register');
            auth()->logout();
        }

        Volt::test('auth.register')
            ->set('type', 'business')
            ->set('name', 'Pessoa 6')
            ->set('email', 'p6@exemplo.ao')
            ->set('password', 'password')
            ->set('password_confirmation', 'password')
            ->call('register')
            ->assertHasErrors('email');

        $this->assertSame(5, User::count());
    }

    public function test_booking_emails_are_queued_after_commit(): void
    {
        $notification = new BookingConfirmed(new Booking);

        $this->assertInstanceOf(ShouldQueue::class, $notification);
        $this->assertTrue($notification->afterCommit);
    }

    public function test_demo_is_not_seeded_when_disabled(): void
    {
        config(['agendaja.demo' => false]);

        $this->seed(DatabaseSeeder::class);

        $this->assertSame(0, Business::count());
        $this->assertSame(0, User::count());
    }

    public function test_legal_pages_are_public_and_linked(): void
    {
        $this->get(route('legal.terms'))->assertOk()->assertSee('Termos de utilização');
        $this->get(route('legal.privacy'))->assertOk()->assertSee('Lei n.º 22/11', false);
        $this->get(route('register'))->assertSee(route('legal.privacy'));
    }

    public function test_legal_slugs_are_reserved(): void
    {
        $this->assertContains('termos', Business::RESERVED_SLUGS);
        $this->assertContains('privacidade', Business::RESERVED_SLUGS);
    }
}
