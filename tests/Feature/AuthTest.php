<?php

namespace Tests\Feature;

use App\Enums\UserStatus;
use App\Notifications\PasswordResetLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Concerns\BuildsAprovData;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use BuildsAprovData;
    use RefreshDatabase;

    private const PANEL_ORIGIN = ['Referer' => 'http://localhost:5173', 'Origin' => 'http://localhost:5173'];

    public function test_customer_logs_in_to_the_app_and_receives_a_token(): void
    {
        $customer = $this->customer(['email' => 'ana@teste.com']);

        $this->postJson('/api/login', ['email' => 'ana@teste.com', 'password' => self::PASSWORD])
            ->assertOk()
            ->assertJsonPath('data.customer.username', $customer->username)
            ->assertJsonStructure(['data' => ['token']]);
    }

    public function test_login_with_wrong_password_is_rejected(): void
    {
        $this->customer(['email' => 'ana@teste.com']);

        $this->postJson('/api/login', ['email' => 'ana@teste.com', 'password' => 'errada123'])
            ->assertUnauthorized();
    }

    public function test_company_account_cannot_log_in_to_the_app(): void
    {
        $this->company(['email' => 'loja@teste.com']);

        $this->postJson('/api/login', ['email' => 'loja@teste.com', 'password' => self::PASSWORD])
            ->assertUnauthorized();
    }

    public function test_company_logs_in_to_the_panel_with_a_session(): void
    {
        $this->company(['email' => 'loja@teste.com']);

        $this->withHeaders(self::PANEL_ORIGIN)
            ->postJson('/api/panel/login', ['email' => 'loja@teste.com', 'password' => self::PASSWORD])
            ->assertOk();

        $this->assertAuthenticated('web');
    }

    public function test_customer_cannot_log_in_to_the_panel(): void
    {
        $this->customer(['email' => 'ana@teste.com']);

        $this->withHeaders(self::PANEL_ORIGIN)
            ->postJson('/api/panel/login', ['email' => 'ana@teste.com', 'password' => self::PASSWORD])
            ->assertUnauthorized();
    }

    public function test_inactive_account_cannot_log_in(): void
    {
        $this->customer(['email' => 'ana@teste.com', 'status' => UserStatus::Inactive]);

        $this->postJson('/api/login', ['email' => 'ana@teste.com', 'password' => self::PASSWORD])
            ->assertForbidden();
    }

    public function test_logout_revokes_the_app_token(): void
    {
        $this->customer(['email' => 'ana@teste.com']);
        $token = $this->postJson('/api/login', ['email' => 'ana@teste.com', 'password' => self::PASSWORD])
            ->json('data.token');

        $this->withToken($token)->postJson('/api/logout')->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_customer_signs_up_with_valid_data(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Ana Souza',
            'username' => 'ana.souza',
            'email' => 'ana@teste.com',
            'birthDate' => '2001-05-10',
            'cpf' => '52998224725',
            'password' => 'senha1234',
        ])->assertCreated()->assertJsonStructure(['data' => ['token']]);

        $this->assertDatabaseHas('customers', ['username' => 'ana.souza', 'cpf' => '52998224725']);
    }

    public function test_sign_up_rejects_invalid_cpf_and_weak_password(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Ana Souza',
            'username' => 'ana.souza',
            'email' => 'ana@teste.com',
            'birthDate' => '2001-05-10',
            'cpf' => '52998224724',
            'password' => 'semnumero',
        ])->assertUnprocessable()->assertJsonValidationErrors(['cpf', 'password']);

        $this->assertDatabaseCount('users', 0);
    }

    public function test_company_signs_up_with_valid_data(): void
    {
        $this->postJson('/api/panel/register', [
            'cnpj' => '11222333000181',
            'name' => 'Cozinha da Vó',
            'email' => 'contato@cozinha.com',
            'phone' => '11999999999',
            'zipCode' => '01001000',
            'street' => 'Praça da Sé',
            'number' => '10',
            'district' => 'Sé',
            'city' => 'São Paulo',
            'state' => 'SP',
            'niche' => 'alimentacao',
            'modality' => 'online',
            'size' => 'small',
            'responsibleName' => 'Marlene Silva',
            'responsibleCpf' => '52998224725',
            'responsibleEmail' => 'marlene@cozinha.com',
            'responsiblePhone' => '11988887777',
            'password' => 'senha1234',
        ])->assertCreated();

        $this->assertDatabaseHas('companies', ['cnpj' => '11222333000181']);
        $this->assertDatabaseHas('users', ['email' => 'marlene@cozinha.com', 'role' => 'company']);
    }

    public function test_company_sign_up_rejects_invalid_cnpj(): void
    {
        $this->postJson('/api/panel/register', ['cnpj' => '11222333000180'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cnpj']);
    }

    public function test_sixth_login_attempt_in_a_minute_is_throttled(): void
    {
        $this->customer(['email' => 'ana@teste.com']);

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/api/login', ['email' => 'ana@teste.com', 'password' => 'errada123'])->assertUnauthorized();
        }

        $this->postJson('/api/login', ['email' => 'ana@teste.com', 'password' => 'errada123'])->assertTooManyRequests();
    }

    public function test_forgot_password_sends_the_reset_email(): void
    {
        Notification::fake();
        $customer = $this->customer(['email' => 'ana@teste.com']);

        $this->postJson('/api/password/forgot', ['email' => 'ana@teste.com'])->assertOk();

        Notification::assertSentTo($customer->user, PasswordResetLink::class);
    }
}
