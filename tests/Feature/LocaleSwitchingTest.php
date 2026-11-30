<?php

namespace Tests\Feature;

use App\Models\Carrier;
use App\Models\Location;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class LocaleSwitchingTest extends TestCase
{
    use RefreshDatabase;

    private function seedUsersAndShipment(): array
    {
        $admin = User::create([
            'name' => 'Admin CargoTrace',
            'email' => 'admin@cargotrace.test',
            'password' => Hash::make('password123'),
            'role' => 'admin',
        ]);

        $operator = User::create([
            'name' => 'Operator CargoTrace',
            'email' => 'operator@cargotrace.test',
            'password' => Hash::make('password123'),
            'role' => 'operator',
        ]);

        $customer = User::create([
            'name' => 'Customer CargoTrace',
            'email' => 'customer@cargotrace.test',
            'password' => Hash::make('password123'),
            'role' => 'customer',
        ]);

        $carrier = Carrier::create([
            'code' => 'MAEU',
            'name' => 'Maersk Line Global',
            'is_active' => true,
        ]);

        $origin = Location::create([
            'code' => 'IDJKT',
            'name' => 'Port of Tanjung Priok',
            'city' => 'Jakarta',
            'country' => 'Indonesia',
            'latitude' => -6.1025,
            'longitude' => 106.8794,
        ]);

        $destination = Location::create([
            'code' => 'NLRTM',
            'name' => 'Port of Rotterdam',
            'city' => 'Rotterdam',
            'country' => 'Netherlands',
            'latitude' => 51.9496,
            'longitude' => 4.1453,
        ]);

        $shipment = Shipment::create([
            'shipment_number' => 'CT-2026-A001',
            'customer_id' => $customer->id,
            'carrier_id' => $carrier->id,
            'origin_location_id' => $origin->id,
            'destination_location_id' => $destination->id,
            'group_code' => 'A',
            'delay_threshold_hours' => 12,
            'current_status' => 'IN_TRANSIT',
            'cargo_type' => 'General Maritime Cargo',
            'weight_kg' => 1500,
            'expected_arrival_at' => now()->addDays(2),
        ]);

        return compact('admin', 'operator', 'customer', 'shipment');
    }

    public function test_guest_defaults_to_indonesian_and_can_switch_to_english_and_back(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Masuk ke CargoTrace')
            ->assertSee('ID')
            ->assertSee('EN');

        $this->from('/login')
            ->get('/lang/en')
            ->assertRedirect('/login')
            ->assertSessionHas('locale', 'en');

        $this->get('/login')
            ->assertOk()
            ->assertSee('Sign in to CargoTrace');

        $this->from('/login')
            ->get('/lang/id')
            ->assertRedirect('/login')
            ->assertSessionHas('locale', 'id');

        $this->get('/login')
            ->assertOk()
            ->assertSee('Masuk ke CargoTrace');
    }

    public function test_invalid_locale_returns_404(): void
    {
        $this->get('/lang/fr')->assertNotFound();
    }

    public function test_all_authenticated_roles_switch_between_id_and_en(): void
    {
        $ctx = $this->seedUsersAndShipment();

        foreach (['admin', 'operator', 'customer'] as $role) {
            $user = $ctx[$role];

            $this->actingAs($user)
                ->get('/lang/id')
                ->assertRedirect();

            $this->actingAs($user)
                ->get('/dashboard')
                ->assertOk()
                ->assertSee('Total Pengiriman');

            $this->actingAs($user)
                ->get('/lang/en')
                ->assertRedirect();

            $this->actingAs($user)
                ->get('/dashboard')
                ->assertOk()
                ->assertSee('Total Shipments');
        }

        // Role-specific views in both languages
        $this->actingAs($ctx['admin'])
            ->get('/lang/id');
        $this->actingAs($ctx['admin'])->get('/master')->assertOk()->assertSee('Kurir &amp; Pelabuhan', false);
        $this->actingAs($ctx['admin'])->get('/audit-logs')->assertOk()->assertSee('Log Audit');

        $this->actingAs($ctx['admin'])
            ->get('/lang/en');
        $this->actingAs($ctx['admin'])->get('/master')->assertOk()->assertSee('Carriers &amp; Ports', false);
        $this->actingAs($ctx['admin'])->get('/audit-logs')->assertOk()->assertSee('Audit Logs');

        $this->actingAs($ctx['operator'])
            ->get('/lang/id');
        $this->actingAs($ctx['operator'])->get('/exceptions')->assertOk()->assertSee('Kendala Pengiriman');

        $this->actingAs($ctx['operator'])
            ->get('/lang/en');
        $this->actingAs($ctx['operator'])->get('/exceptions')->assertOk()->assertSee('Shipment Exceptions');
    }

    public function test_rest_api_remains_isolated_from_web_locale_middleware(): void
    {
        $this->seedUsersAndShipment();

        $this->get('/lang/id');

        $this->getJson('/api/shipments')
            ->assertStatus(401)
            ->assertJson(['message' => 'Unauthenticated. Bearer token is required.']);

        $loginRes = $this->postJson('/api/login', [
            'email' => 'admin@cargotrace.test',
            'password' => 'password123',
        ]);

        $loginRes->assertStatus(200)
            ->assertJson(['message' => 'Authenticated successfully.']);
    }
}
