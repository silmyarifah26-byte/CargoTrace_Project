<?php

namespace Tests\Feature;

use App\Models\Carrier;
use App\Models\Location;
use App\Models\Shipment;
use App\Models\ShipmentException;
use App\Models\TrackingEvent;
use App\Models\User;
use App\Services\MaritimeWeatherService;
use App\Services\ShipmentLifecycleService;
use App\Services\ShipmentSlaService;
use Database\Seeders\CargoTraceSeeder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ComprehensiveAuditTest extends TestCase
{
    use RefreshDatabase;

    public function test_healthcheck_up_endpoint_returns_200(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_seeder_creates_all_demo_accounts_and_realistic_shipments(): void
    {
        $this->seed(CargoTraceSeeder::class);

        $this->assertDatabaseHas('users', ['email' => 'admin@cargotrace.test', 'role' => 'admin']);
        $this->assertDatabaseHas('users', ['email' => 'operator@cargotrace.test', 'role' => 'operator']);
        $this->assertDatabaseHas('users', ['email' => 'customer1@cargotrace.test', 'role' => 'customer']);
        $this->assertDatabaseHas('users', ['email' => 'customer2@cargotrace.test', 'role' => 'customer']);

        $this->assertDatabaseHas('shipments', ['shipment_number' => 'CT-2026-A001', 'group_code' => 'A', 'delay_threshold_hours' => 12]);
        $this->assertDatabaseHas('shipments', ['shipment_number' => 'CT-2026-B001', 'group_code' => 'B', 'delay_threshold_hours' => 18]);
        $this->assertDatabaseHas('shipments', ['shipment_number' => 'CT-2026-C001', 'group_code' => 'C', 'delay_threshold_hours' => 24]);

        $this->assertGreaterThanOrEqual(3, TrackingEvent::count());
        $this->assertGreaterThanOrEqual(3, ShipmentException::count());
    }

    public function test_web_rbac_and_customer_ownership_isolation(): void
    {
        $this->seed(CargoTraceSeeder::class);

        $admin = User::where('email', 'admin@cargotrace.test')->firstOrFail();
        $operator = User::where('email', 'operator@cargotrace.test')->firstOrFail();
        $customer1 = User::where('email', 'customer1@cargotrace.test')->firstOrFail();
        $customer2 = User::where('email', 'customer2@cargotrace.test')->firstOrFail();

        $shipmentB = Shipment::where('shipment_number', 'CT-2026-B001')->firstOrFail(); // owned by customer2

        // Admin can access master & audit-logs
        $this->actingAs($admin)->get('/master')->assertOk();
        $this->actingAs($admin)->get('/audit-logs')->assertOk();

        // Operator cannot access admin-only master/audit-logs, can access exceptions
        $this->actingAs($operator)->get('/master')->assertStatus(403);
        $this->actingAs($operator)->get('/audit-logs')->assertStatus(403);
        $this->actingAs($operator)->get('/exceptions')->assertOk();

        // Customer cannot access master, audit-logs, exceptions, or another customer's shipment
        $this->actingAs($customer1)->get('/master')->assertStatus(403);
        $this->actingAs($customer1)->get('/audit-logs')->assertStatus(403);
        $this->actingAs($customer1)->get('/exceptions')->assertStatus(403);
        $this->actingAs($customer1)->get("/shipments/{$shipmentB->id}")->assertStatus(403);
        $this->actingAs($customer1)->post("/shipments/{$shipmentB->id}/events", [
            'status' => 'DELIVERED',
            'description' => 'Unauthorized',
        ])->assertStatus(403);

        // Customer2 can view own shipment
        Http::fake(['*' => Http::response(['current' => ['temperature_2m' => 18, 'wind_speed_10m' => 10, 'weather_code' => 0]], 200)]);
        $this->actingAs($customer2)->get("/shipments/{$shipmentB->id}")->assertOk();
    }

    public function test_lifecycle_rejects_invalid_transitions_delivered_revert_and_earlier_occurred_at(): void
    {
        $this->seed(CargoTraceSeeder::class);

        $operator = User::where('email', 'operator@cargotrace.test')->firstOrFail();
        $deliveredShipment = Shipment::where('shipment_number', 'CT-2026-C001')->firstOrFail();
        $inTransitShipment = Shipment::where('shipment_number', 'CT-2026-A001')->firstOrFail();

        /** @var ShipmentLifecycleService $lifecycle */
        $lifecycle = app(ShipmentLifecycleService::class);

        // Cannot revert DELIVERED
        $threw = false;
        try {
            $lifecycle->recordTrackingEvent($deliveredShipment, [
                'status' => 'IN_TRANSIT',
                'description' => 'Invalid revert from delivered.',
            ], $operator);
        } catch (DomainException) {
            $threw = true;
        }
        $this->assertTrue($threw, 'Expected DomainException when reverting DELIVERED shipment.');

        // Cannot transition backwards IN_TRANSIT -> BOOKED via API (returns 422)
        $login = $this->postJson('/api/login', [
            'email' => 'operator@cargotrace.test',
            'password' => 'password123',
        ])->assertOk();
        $token = $login->json('token');

        $this->withToken($token)->postJson("/api/shipments/{$inTransitShipment->id}/tracking", [
            'status' => 'BOOKED',
            'description' => 'Invalid backward transition.',
        ])->assertStatus(422);

        // Cannot submit occurred_at earlier than latest event
        $this->withToken($token)->postJson("/api/shipments/{$inTransitShipment->id}/tracking", [
            'status' => 'IN_TRANSIT',
            'description' => 'Out-of-order timestamp.',
            'occurred_at' => now()->subDays(30)->toIso8601String(),
        ])->assertStatus(422);
    }

    public function test_sla_service_thresholds_and_severity_classification(): void
    {
        /** @var ShipmentSlaService $sla */
        $sla = app(ShipmentSlaService::class);

        $this->assertSame(12, $sla->thresholdHoursFor('A'));
        $this->assertSame(18, $sla->thresholdHoursFor('B'));
        $this->assertSame(24, $sla->thresholdHoursFor('C'));

        $lowDelay = new Shipment(['group_code' => 'A', 'current_status' => 'IN_TRANSIT', 'expected_arrival_at' => now()->subHours(15)]);
        $evalLow = $sla->evaluate($lowDelay);
        $this->assertTrue($evalLow['is_breached']);
        $this->assertSame('low', $evalLow['severity']);

        $medDelay = new Shipment(['group_code' => 'A', 'current_status' => 'IN_TRANSIT', 'expected_arrival_at' => now()->subHours(22)]);
        $evalMed = $sla->evaluate($medDelay);
        $this->assertTrue($evalMed['is_breached']);
        $this->assertSame('medium', $evalMed['severity']);

        $highDelay = new Shipment(['group_code' => 'A', 'current_status' => 'IN_TRANSIT', 'expected_arrival_at' => now()->subHours(40)]);
        $evalHigh = $sla->evaluate($highDelay);
        $this->assertTrue($evalHigh['is_breached']);
        $this->assertSame('high', $evalHigh['severity']);
    }

    public function test_maritime_weather_service_handles_success_cache_and_failures(): void
    {
        Cache::flush();
        /** @var MaritimeWeatherService $weather */
        $weather = app(MaritimeWeatherService::class);

        $missing = $weather->fetchLocationWeather(null, null, 'Unknown');
        $this->assertFalse($missing['available']);

        Http::fake([
            '*' => Http::sequence()
                ->push(['current' => ['temperature_2m' => 29.4, 'wind_speed_10m' => 14.2, 'weather_code' => 0, 'time' => '2026-12-08T07:00']], 200)
                ->push([], 500)
                ->push(['current' => []], 200),
        ]);

        $ok = $weather->fetchLocationWeather(-6.1025, 106.8794, 'Port of Tanjung Priok');
        $this->assertTrue($ok['available']);
        $this->assertSame(29.4, $ok['temperature_c']);

        $err = $weather->fetchLocationWeather(1.2644, 103.8223, 'Port of Singapore');
        $this->assertFalse($err['available']);

        $empty = $weather->fetchLocationWeather(51.9496, 4.1453, 'Port of Rotterdam');
        $this->assertFalse($empty['available']);
    }

    public function test_web_search_filter_sort_and_full_api_crud_json_responses(): void
    {
        $this->seed(CargoTraceSeeder::class);

        $admin = User::where('email', 'admin@cargotrace.test')->firstOrFail();

        // Web dashboard & shipment filters
        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('CT-2026-A001');
        $this->actingAs($admin)
            ->get('/shipments?search=CT-2026-B001&group_code=B&delay_status=delayed&sort=delay_hours')
            ->assertOk()
            ->assertSee('CT-2026-B001')
            ->assertDontSee('CT-2026-C001');

        // API 404 returns JSON even without Accept header
        $token = $this->postJson('/api/login', [
            'email' => 'admin@cargotrace.test',
            'password' => 'password123',
        ])->assertOk()->json('token');

        $this->withHeaders(['Authorization' => "Bearer {$token}"])
            ->get('/api/shipments/999999')
            ->assertStatus(404)
            ->assertHeader('content-type', 'application/json');

        $this->withToken($token)->getJson('/api/user')->assertOk();
        $this->withToken($token)->getJson('/api/carriers')->assertOk();
        $this->withToken($token)->getJson('/api/locations')->assertOk();

        // API create -> update -> exception -> resolve -> delete -> logout
        $carrier = Carrier::firstOrFail();
        $origin = Location::firstOrFail();
        $dest = Location::where('id', '!=', $origin->id)->firstOrFail();
        $customer = User::where('role', 'customer')->firstOrFail();

        $created = $this->withToken($token)->postJson('/api/shipments', [
            'shipment_number' => 'CT-2026-API1',
            'customer_id' => $customer->id,
            'carrier_id' => $carrier->id,
            'origin_location_id' => $origin->id,
            'destination_location_id' => $dest->id,
            'group_code' => 'A',
        ])->assertStatus(201);

        $shipmentId = $created->json('data.id');

        $this->withToken($token)->patchJson("/api/shipments/{$shipmentId}", [
            'group_code' => 'B',
        ])->assertOk();

        $exc = $this->withToken($token)->postJson("/api/shipments/{$shipmentId}/exceptions", [
            'exception_type' => 'PORT_CONGESTION',
            'severity' => 'medium',
            'notes' => 'Berth queue delay.',
        ])->assertStatus(201);

        $excId = $exc->json('data.id');
        $this->withToken($token)->patchJson("/api/exceptions/{$excId}", [
            'status' => 'resolved',
        ])->assertOk();

        $this->withToken($token)->deleteJson("/api/shipments/{$shipmentId}")->assertOk();
        $this->withToken($token)->postJson('/api/logout')->assertOk();
    }
}
