<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Carrier;
use App\Models\Location;
use App\Models\Notification;
use App\Models\Shipment;
use App\Models\ShipmentException;
use App\Models\ShipmentItem;
use App\Models\TrackingEvent;
use App\Models\User;
use App\Services\MaritimeWeatherService;
use App\Services\ShipmentLifecycleService;
use App\Services\ShipmentSlaService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ShipmentController extends Controller
{
    public function __construct(
        private readonly ShipmentLifecycleService $lifecycleService,
        private readonly ShipmentSlaService $slaService,
        private readonly MaritimeWeatherService $weatherService
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();

        $allowedSorts = [
            'latest' => ['column' => 'id', 'direction' => 'desc'],
            'shipment_number' => ['column' => 'shipment_number', 'direction' => 'asc'],
            'expected_arrival_at' => ['column' => 'expected_arrival_at', 'direction' => 'asc'],
            'delay_hours' => ['column' => 'delay_hours', 'direction' => 'desc'],
        ];

        $sortKey = (string) $request->query('sort', 'latest');
        $sortConfig = $allowedSorts[$sortKey] ?? $allowedSorts['latest'];

        $query = Shipment::with(['carrier', 'originLocation', 'destinationLocation'])
            ->orderBy($sortConfig['column'], $sortConfig['direction']);

        if ($sortKey !== 'latest') {
            $query->orderByDesc('id');
        }

        if ($user->role === 'customer') {
            $query->where('customer_id', $user->id);
        }

        if ($request->filled('status')) {
            $query->where('current_status', $request->string('status')->toString());
        }

        if ($request->filled('carrier_id')) {
            $query->where('carrier_id', $request->integer('carrier_id'));
        }

        if ($request->filled('origin_id')) {
            $query->where('origin_location_id', $request->integer('origin_id'));
        }

        if ($request->filled('destination_id')) {
            $query->where('destination_location_id', $request->integer('destination_id'));
        }

        if ($request->filled('group_code')) {
            $query->where('group_code', strtoupper($request->string('group_code')->toString()));
        }

        if ($request->filled('delay_status')) {
            $delayStatus = $request->string('delay_status')->toString();
            if ($delayStatus === 'delayed') {
                $query->where('is_delayed', true);
            } elseif ($delayStatus === 'on_time') {
                $query->where('is_delayed', false);
            }
        }

        if ($request->filled('search')) {
            $search = trim($request->string('search')->toString());
            $query->where(function ($sub) use ($search) {
                $sub->where('shipment_number', 'like', "%{$search}%")
                    ->orWhere('cargo_type', 'like', "%{$search}%")
                    ->orWhereHas('carrier', fn ($c) => $c->where('code', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"))
                    ->orWhereHas('originLocation', fn ($l) => $l->where('code', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"))
                    ->orWhereHas('destinationLocation', fn ($l) => $l->where('code', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"));
            });
        }

        $shipments = $query->paginate(10)->withQueryString();

        $slaEvaluations = $shipments->getCollection()->mapWithKeys(
            fn (Shipment $item) => [$item->id => $this->slaService->evaluate($item)]
        );

        $carriers = Carrier::where('is_active', true)->orderBy('code')->get();
        $locations = Location::orderBy('name')->get();

        return view('shipments.index', [
            'shipments' => $shipments,
            'slaService' => $this->slaService,
            'slaEvaluations' => $slaEvaluations,
            'carriers' => $carriers,
            'locations' => $locations,
            'sortKey' => $sortKey,
        ]);
    }

    public function create(Request $request): View
    {
        if (! in_array($request->user()->role, ['admin', 'operator'], true)) {
            abort(403, __('You do not have permission to create shipments.'));
        }

        $customers = User::where('role', 'customer')->orderBy('name')->get();
        $carriers = Carrier::where('is_active', true)->orderBy('code')->get();
        $locations = Location::orderBy('name')->get();

        return view('shipments.create', [
            'customers' => $customers,
            'carriers' => $carriers,
            'locations' => $locations,
            'groupThresholds' => ShipmentSlaService::GROUP_THRESHOLDS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $request->user();
        if (! in_array($user->role, ['admin', 'operator'], true)) {
            abort(403, __('You do not have permission to create shipments.'));
        }

        $rawItems = collect($request->input('items', []))
            ->filter(function ($item) {
                if (! is_array($item)) {
                    return false;
                }

                return trim((string) ($item['item_name'] ?? '')) !== ''
                    || trim((string) ($item['sku'] ?? '')) !== ''
                    || trim((string) ($item['weight_kg'] ?? '')) !== ''
                    || trim((string) ($item['declared_value'] ?? '')) !== '';
            })
            ->values()
            ->all();

        $request->merge([
            'shipment_number' => strtoupper(trim((string) $request->input('shipment_number', ''))),
            'group_code' => strtoupper(trim((string) $request->input('group_code', 'A'))),
            'items' => $rawItems,
        ]);

        $validated = $request->validate([
            'shipment_number' => ['required', 'string', 'max:50', 'unique:shipments,shipment_number'],
            'customer_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->where(fn ($query) => $query->where('role', 'customer')),
            ],
            'carrier_id' => ['required', 'integer', 'exists:carriers,id'],
            'origin_location_id' => ['required', 'integer', 'exists:locations,id'],
            'destination_location_id' => ['required', 'integer', 'exists:locations,id', 'different:origin_location_id'],
            'group_code' => ['required', 'string', Rule::in(['A', 'B', 'C'])],
            'cargo_type' => ['required', 'string', 'max:100'],
            'weight_kg' => ['required', 'numeric', 'min:0.01'],
            'volume_m3' => ['nullable', 'numeric', 'min:0'],
            'expected_departure_at' => ['nullable', 'date'],
            'expected_arrival_at' => [
                'nullable',
                'date',
                Rule::when($request->filled('expected_departure_at'), ['after_or_equal:expected_departure_at']),
            ],
            'estimated_arrival_at' => ['nullable', 'date'],
            'items' => ['nullable', 'array'],
            'items.*.item_name' => ['required', 'string', 'max:150'],
            'items.*.sku' => ['nullable', 'string', 'max:60'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            'items.*.weight_kg' => ['nullable', 'numeric', 'min:0'],
            'items.*.declared_value' => ['nullable', 'numeric', 'min:0'],
        ], [
            'shipment_number.unique' => __('The shipment number has already been taken.'),
            'customer_id.exists' => __('The selected customer must be a valid customer account.'),
            'destination_location_id.different' => __('The destination port must be different from the origin port.'),
            'expected_arrival_at.after_or_equal' => __('Expected arrival must be after or equal to expected departure.'),
        ]);

        $groupCode = $validated['group_code'];
        $thresholdHours = $this->slaService->thresholdHoursFor($groupCode);

        $shipment = DB::transaction(function () use ($validated, $groupCode, $thresholdHours, $user) {
            $origin = Location::findOrFail($validated['origin_location_id']);

            $shipment = Shipment::create([
                'shipment_number' => $validated['shipment_number'],
                'customer_id' => (int) $validated['customer_id'],
                'carrier_id' => (int) $validated['carrier_id'],
                'origin_location_id' => (int) $validated['origin_location_id'],
                'destination_location_id' => (int) $validated['destination_location_id'],
                'group_code' => $groupCode,
                'delay_threshold_hours' => $thresholdHours,
                'cargo_type' => trim($validated['cargo_type']),
                'weight_kg' => round((float) $validated['weight_kg'], 2),
                'volume_m3' => isset($validated['volume_m3']) && $validated['volume_m3'] !== ''
                    ? round((float) $validated['volume_m3'], 3)
                    : null,
                'expected_departure_at' => $validated['expected_departure_at'] ?? null,
                'expected_arrival_at' => $validated['expected_arrival_at'] ?? null,
                'estimated_arrival_at' => $validated['estimated_arrival_at'] ?? null,
                'current_status' => 'CREATED',
                'is_delayed' => false,
                'delay_hours' => 0,
            ]);

            $itemsInput = $validated['items'] ?? [];
            foreach ($itemsInput as $item) {
                ShipmentItem::create([
                    'shipment_id' => $shipment->id,
                    'sku' => isset($item['sku']) && trim((string) $item['sku']) !== '' ? trim((string) $item['sku']) : null,
                    'item_name' => trim((string) $item['item_name']),
                    'quantity' => (int) $item['quantity'],
                    'weight_kg' => isset($item['weight_kg']) && $item['weight_kg'] !== '' ? round((float) $item['weight_kg'], 2) : 0,
                    'declared_value' => isset($item['declared_value']) && $item['declared_value'] !== '' ? round((float) $item['declared_value'], 2) : 0,
                ]);
            }

            $slaResult = $this->slaService->evaluate($shipment);
            $shipment->update([
                'is_delayed' => $slaResult['is_breached'],
                'delay_hours' => $slaResult['overdue_hours'],
                'delay_severity' => $slaResult['severity'],
            ]);

            TrackingEvent::create([
                'shipment_id' => $shipment->id,
                'location_id' => $origin->id,
                'created_by' => $user->id,
                'status' => 'CREATED',
                'event_type' => $slaResult['is_breached'] ? 'exception' : 'NORMAL',
                'location_label' => $origin->name . ($origin->city ? ', ' . $origin->city : ''),
                'latitude' => $origin->latitude,
                'longitude' => $origin->longitude,
                'description' => 'Shipment created and registered at origin port.',
                'occurred_at' => now(),
            ]);

            if ($slaResult['is_breached']) {
                ShipmentException::create([
                    'shipment_id' => $shipment->id,
                    'reported_by' => $user->id,
                    'exception_type' => 'sla_delay',
                    'severity' => $slaResult['severity'] ?? 'high',
                    'status' => 'open',
                    'notes' => "SLA threshold ({$slaResult['threshold_hours']}h) exceeded by {$slaResult['overdue_hours']}h upon shipment creation.",
                    'detected_at' => now(),
                ]);
            }

            $recipientIds = User::whereIn('role', ['admin', 'operator'])
                ->pluck('id')
                ->push($shipment->customer_id)
                ->filter()
                ->unique();

            foreach ($recipientIds as $recipientId) {
                Notification::create([
                    'user_id' => $recipientId,
                    'shipment_id' => $shipment->id,
                    'title' => "Shipment Created — {$shipment->shipment_number}",
                    'message' => "New shipment {$shipment->shipment_number} ({$shipment->cargo_type}) registered from {$origin->name}.",
                    'type' => $slaResult['is_breached'] ? 'sla_breach' : 'shipment_created',
                    'read_at' => null,
                ]);
            }

            AuditLog::create([
                'actor_id' => $user->id,
                'action' => 'SHIPMENT_CREATED',
                'entity_type' => Shipment::class,
                'entity_id' => $shipment->id,
                'metadata' => [
                    'shipment_number' => $shipment->shipment_number,
                    'customer_id' => $shipment->customer_id,
                    'carrier_id' => $shipment->carrier_id,
                    'origin_location_id' => $shipment->origin_location_id,
                    'destination_location_id' => $shipment->destination_location_id,
                    'group_code' => $groupCode,
                    'delay_threshold_hours' => $thresholdHours,
                    'items_count' => count($itemsInput),
                    'sla' => $slaResult,
                ],
                'created_at' => now(),
            ]);

            return $shipment;
        });

        return redirect()
            ->route('shipments.show', $shipment)
            ->with('success', __('New shipment created successfully.'));
    }

    public function show(Request $request, Shipment $shipment): View
    {
        $this->authorizeShipmentAccess($request, $shipment);

        $shipment->load([
            'customer',
            'carrier',
            'originLocation',
            'destinationLocation',
            'items',
            'trackingEvents' => fn ($q) => $q->with('location')->orderBy('occurred_at')->orderBy('id'),
            'exceptions',
        ]);

        $locations = Location::orderBy('name')->get();
        $slaEval = $this->slaService->evaluate($shipment);

        $targetLocation = $shipment->destinationLocation ?? $shipment->originLocation;
        $destinationWeather = $this->weatherService->fetchLocationWeather(
            $targetLocation?->latitude !== null ? (float) $targetLocation->latitude : null,
            $targetLocation?->longitude !== null ? (float) $targetLocation->longitude : null,
            $targetLocation
                ? ($targetLocation->name . ($targetLocation->city ? ' (' . $targetLocation->city . ')' : ''))
                : __('Destination')
        );

        return view('shipments.show', [
            'shipment' => $shipment,
            'locations' => $locations,
            'slaEval' => $slaEval,
            'isOverdue' => $slaEval['is_breached'],
            'overdueHours' => $slaEval['overdue_hours'],
            'thresholdHours' => $slaEval['threshold_hours'],
            'destinationWeather' => $destinationWeather,
        ]);
    }

    public function storeEvent(Request $request, Shipment $shipment): RedirectResponse
    {
        if (! in_array($request->user()->role, ['admin', 'operator'], true)) {
            abort(403, __('You do not have permission to update shipment status.'));
        }

        $validated = $request->validate([
            'status' => ['required', 'string', 'max:50'],
            'location_id' => ['nullable', 'integer', 'exists:locations,id'],
            'description' => ['required', 'string', 'max:500'],
            'occurred_at' => ['nullable', 'date'],
            'delay_reason' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->lifecycleService->recordTrackingEvent($shipment, $validated, $request->user());
        } catch (DomainException $e) {
            return back()
                ->withInput()
                ->withErrors(['status' => $e->getMessage()]);
        }

        return back()->with('success', __('Tracking event, shipment status, notifications, and audit log updated successfully.'));
    }

    private function authorizeShipmentAccess(Request $request, Shipment $shipment): void
    {
        $user = $request->user();

        if (in_array($user->role, ['admin', 'operator'], true)) {
            return;
        }

        if ($shipment->customer_id !== $user->id) {
            abort(403, __('You do not have permission to view this shipment.'));
        }
    }
}