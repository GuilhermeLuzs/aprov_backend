<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Tests\Concerns\BuildsAprovData;
use Tests\TestCase;

class SearchTest extends TestCase
{
    use BuildsAprovData;
    use DatabaseTruncation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->beforeApplicationDestroyed(fn () => $this->truncateTablesForAllConnections());
    }

    public function test_company_catalog_is_filtered_by_text(): void
    {
        $company = $this->company();
        $this->item($company, ['title' => 'Pudim de leite']);
        $this->item($company, ['title' => 'Torta de limão']);
        $this->actingAsPanel($company->user);

        $this->getJson('/api/panel/items?search=pudim')
            ->assertOk()
            ->assertJsonFragment(['title' => 'Pudim de leite'])
            ->assertJsonMissing(['title' => 'Torta de limão']);
    }

    public function test_customer_finds_people_by_name(): void
    {
        $this->customer(['username' => 'carla.doces', 'name' => 'Carla Mendes']);
        $this->customer(['username' => 'bruno.tech', 'name' => 'Bruno Costa']);
        $this->actingAsCustomer($this->customer());

        $this->getJson('/api/customers?search=carla')
            ->assertOk()
            ->assertJsonFragment(['username' => 'carla.doces'])
            ->assertJsonMissing(['username' => 'bruno.tech']);
    }

    public function test_master_finds_accounts_by_text(): void
    {
        $this->customer(['username' => 'carla.doces', 'name' => 'Carla Mendes']);
        $this->customer(['username' => 'bruno.tech', 'name' => 'Bruno Costa']);
        $this->actingAsPanel($this->master());

        $this->getJson('/api/panel/master/accounts?kind=customer&query=carla')
            ->assertOk()
            ->assertJsonPath('data.0.username', 'carla.doces')
            ->assertJsonMissing(['username' => 'bruno.tech']);
    }
}
