<?php

namespace Tests\Feature;

use App\Models\Carrier;
use App\Models\Location;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ShipmentCreationTest extends TestCase
{
    use RefreshDatabase;

    private function createContext(): array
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
            'name' => 'Customer Alpha',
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

        return compact('admin', 'operator', 'customer', 'carrier', 'origin', 'destination');
    }

    public function test_operator_and_admin_can_view_create_form_and_store_shipment_with_items_and_audit_log(): void
    {
        $ctx = $this->createContext();

        $this->actingAs($ctx['operator'])
            ->get('/shipments')
            ->assertOk()
            ->assertSee(route('shipments.create'));

        $this->actingAs($ctx['operator'])
            ->get('/shipments/create')
            ->assertOk()
            ->assertSee($ctx['customer']->name)
            ->assertSee($ctx['carrier']->name);

        $response = $this->actingAs($ctx['operator'])
            ->post('/shipments', [
                'shipment_number' => 'ct-2026-op01',
                'customer_id' => $ctx['customer']->id,
                'carrier_id' => $ctx['carrier']->id,
                'origin_location_id' => $ctx['origin']->id,
                'destination_location_id' => $ctx['destination']->id,
                'group_code' => 'B',
                'cargo_type' => 'Coffee & Spices Container',
                'weight_kg' => 12500.5,
                'volume_m3' => 24.5,
                'expected_departure_at' => now()->addDay()->format('Y-m-d\TH:i'),
                'expected_arrival_at' => now()->addDays(5)->format('Y-m-d\TH:i'),
                'items' => [
                    [
                        'item_name' => 'Aceh Gayo Coffee Beans',
                        'sku' => 'GAYO-01',
                        'quantity' => 100,
                        'weight_kg' => 6000,
                        'declared_value' => 25000,
                    ],
                ],
            ]);

        $shipment = Shipment::where('shipment_number', 'CT-2026-OP01')->first();
        $this->assertNotNull($shipment);
        $this->assertSame('B', $shipment->group_code);
        $this->assertSame(18, $shipment->delay_threshold_hours);
        $this->assertSame('CREATED', $shipment->current_status);

        $response->assertRedirect(route('shipments.show', $shipment));

        $this->assertDatabaseHas('shipment_items', [
            'shipment_id' => $shipment->id,
            'item_name' => 'Aceh Gayo Coffee Beans',
            'sku' => 'GAYO-01',
            'quantity' => 100,
        ]);

        $this->assertDatabaseHas('tracking_events', [
            'shipment_id' => $shipment->id,
            'status' => 'CREATED',
            'location_id' => $ctx['origin']->id,
        ]);

        $this->assertDatabaseHas('notifications', [
            'user_id' => $ctx['customer']->id,
            'shipment_id' => $shipment->id,
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $ctx['operator']->id,
            'action' => 'SHIPMENT_CREATED',
            'entity_type' => Shipment::class,
            'entity_id' => $shipment->id,
        ]);

        // Admin can also view and create shipment
        $this->actingAs($ctx['admin'])
            ->get('/shipments/create')
            ->assertOk();

        $adminRes = $this->actingAs($ctx['admin'])
            ->post('/shipments', [
                'shipment_number' => 'CT-2026-ADM1',
                'customer_id' => $ctx['customer']->id,
                'carrier_id' => $ctx['carrier']->id,
                'origin_location_id' => $ctx['origin']->id,
                'destination_location_id' => $ctx['destination']->id,
                'group_code' => 'C',
                'cargo_type' => 'Industrial Parts',
                'weight_kg' => 5000,
            ]);

        $adminShipment = Shipment::where('shipment_number', 'CT-2026-ADM1')->first();
        $this->assertNotNull($adminShipment);
        $this->assertSame(24, $adminShipment->delay_threshold_hours);
        $adminRes->assertRedirect(route('shipments.show', $adminShipment));

        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $ctx['admin']->id,
            'action' => 'SHIPMENT_CREATED',
            'entity_id' => $adminShipment->id,
        ]);
    }

    public function test_customer_cannot_access_create_form_or_store_shipment(): void
    {
        $ctx = $this->createContext();

        $this->actingAs($ctx['customer'])
            ->get('/shipments')
            ->assertOk()
            ->assertDontSee(route('shipments.create'));

        $this->actingAs($ctx['customer'])
            ->get('/shipments/create')
            ->assertStatus(403);

        $this->actingAs($ctx['customer'])
            ->post('/shipments', [
                'shipment_number' => 'CT-2026-CUST',
                'customer_id' => $ctx['customer']->id,
                'carrier_id' => $ctx['carrier']->id,
                'origin_location_id' => $ctx['origin']->id,
                'destination_location_id' => $ctx['destination']->id,
                'group_code' => 'A',
                'cargo_type' => 'Textiles',
                'weight_kg' => 1000,
            ])
            ->assertStatus(403);

        $this->assertDatabaseMissing('shipments', [
            'shipment_number' => 'CT-2026-CUST',
        ]);
    }

    public function test_shipment_creation_validates_business_rules(): void
    {
        $ctx = $this->createContext();

        $this->actingAs($ctx['operator'])
            ->post('/shipments', [
                'shipment_number' => 'CT-2026-BAD1',
                'customer_id' => $ctx['operator']->id, // not a customer role
                'carrier_id' => $ctx['carrier']->id,
                'origin_location_id' => $ctx['origin']->id,
                'destination_location_id' => $ctx['origin']->id, // same as origin
                'group_code' => 'Z', // invalid group
                'cargo_type' => 'General Cargo',
                'weight_kg' => 100,
            ])
            ->assertSessionHasErrors([
                'customer_id',
                'destination_location_id',
                'group_code',
            ]);
    }
}
