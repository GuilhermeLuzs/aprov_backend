<?php

namespace Tests\Concerns;

use App\Enums\CoinRuleTopic;
use App\Enums\ItemKind;
use App\Models\CompanyCoin;
use App\Models\CompanyCoinRuleTopic;
use App\Models\CustomerCoinBalance;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Item;
use App\Models\Review;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

trait BuildsAprovData
{
    protected const PASSWORD = 'senha1234';

    private int $sequence = 0;

    protected function customer(array $attributes = []): Customer
    {
        $number = ++$this->sequence;
        $user = User::create([
            'name' => $attributes['name'] ?? "Cliente {$number}",
            'email' => $attributes['email'] ?? "cliente{$number}@teste.com",
            'password' => self::PASSWORD,
            'role' => UserRole::Customer,
            'status' => $attributes['status'] ?? UserStatus::Active,
        ]);

        return $user->customer()->create([
            'username' => $attributes['username'] ?? "cliente{$number}",
            'cpf' => $attributes['cpf'] ?? str_pad((string) $number, 11, '0', STR_PAD_LEFT),
            'birth_date' => '2000-01-01',
        ]);
    }

    protected function company(array $attributes = []): Company
    {
        $number = ++$this->sequence;
        $user = User::create([
            'name' => "Responsável {$number}",
            'email' => $attributes['email'] ?? "empresa{$number}@teste.com",
            'password' => self::PASSWORD,
            'role' => UserRole::Company,
            'status' => $attributes['status'] ?? UserStatus::Active,
        ]);

        return $user->company()->create([
            'cnpj' => str_pad((string) $number, 14, '0', STR_PAD_LEFT),
            'name' => $attributes['name'] ?? "Empresa {$number}",
            'email' => "contato{$number}@teste.com",
            'phone' => '11999999999',
            'zip_code' => '01001000',
            'street' => 'Praça da Sé',
            'number' => '1',
            'district' => 'Sé',
            'city' => 'São Paulo',
            'state' => 'SP',
            'responsible_name' => "Responsável {$number}",
            'responsible_cpf' => '52998224725',
            'responsible_phone' => '11999999999',
            'niche' => 'alimentacao',
            'modality' => 'online',
            'size' => 'small',
        ]);
    }

    protected function master(): User
    {
        $number = ++$this->sequence;

        return User::create([
            'name' => "Master {$number}",
            'email' => "master{$number}@teste.com",
            'password' => self::PASSWORD,
            'role' => UserRole::Master,
            'status' => UserStatus::Active,
        ]);
    }

    protected function item(Company $company, array $attributes = []): Item
    {
        return Item::create($attributes + [
            'company_id' => $company->id,
            'kind' => ItemKind::Product,
            'categories' => ['alimentacao'],
            'title' => 'Bolo de cenoura',
            'description' => 'Bolo caseiro com cobertura de chocolate.',
            'is_active' => true,
        ]);
    }

    protected function tag(array $attributes = []): Tag
    {
        return Tag::create($attributes + [
            'name' => 'Chegou no prazo '.Str::random(4),
            'sentiment' => 'positive',
            'characteristic' => 'entrega',
            'categories' => [],
        ]);
    }

    protected function review(Customer $customer, Item $item, array $attributes = []): Review
    {
        return Review::create($attributes + [
            'customer_id' => $customer->id,
            'item_id' => $item->id,
            'delivery_rating' => 5,
            'quality_rating' => 4,
            'conformity_rating' => 5,
            'value_rating' => 4,
            'average_rating' => 4.5,
            'comment' => 'Muito bom, chegou rápido e bem embalado.',
            'would_buy_again' => true,
        ]);
    }

    protected function coin(Company $company, bool $enabled = true): CompanyCoin
    {
        return $company->coin()->create([
            'is_enabled' => $enabled,
            'name' => 'Vózinha',
            'color' => '#C34F0C',
            'icon' => 'cake',
            'coin_rate' => 1,
            'real_value_rate' => 0.1,
        ]);
    }

    protected function rewardTopic(Company $company, CoinRuleTopic $topic, array $values = []): CompanyCoinRuleTopic
    {
        return $company->coinRuleTopics()->create($values + [
            'kind' => ItemKind::Product,
            'topic' => $topic,
            'coins' => 10,
            'points' => 5,
            'xp' => 20,
        ]);
    }

    protected function balance(Customer $customer, Company $company, int $coins): CustomerCoinBalance
    {
        return CustomerCoinBalance::create([
            'customer_id' => $customer->id,
            'company_id' => $company->id,
            'balance' => $coins,
        ]);
    }

    protected function actingAsCustomer(Customer $customer): Customer
    {
        Sanctum::actingAs($customer->user);

        return $customer;
    }

    protected function actingAsPanel(User $user): User
    {
        Sanctum::actingAs($user);
        $this->actingAs($user, 'web');

        return $user;
    }
}
