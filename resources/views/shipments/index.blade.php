@extends('layouts.app')

@section('title', __('Shipments & SLA Monitoring'))
@section('page-title', __('Shipments & SLA Monitoring'))

@section('content')
<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">{{ __('Shipments & SLA Monitoring') }}</h1>
            <p class="text-sm text-slate-500">
                {{ __('Delay Thresholds — Group A: 12h • Group B: 18h • Group C: 24h') }}
            </p>
        </div>
        <div class="flex items-center gap-2.5">
            @if (in_array(auth()->user()->role, ['admin', 'operator'], true))
                <a href="{{ route('shipments.create') }}"
                   class="inline-flex items-center justify-center px-4 py-2 text-sm font-semibold rounded-lg bg-slate-950 text-white hover:bg-slate-800">
                    + {{ __('Add Shipment') }}
                </a>
            @endif
            <a href="{{ route('notifications.index') }}"
               class="inline-flex items-center justify-center px-4 py-2 text-sm font-medium rounded-lg border border-slate-300 bg-white text-slate-700 hover:bg-slate-50">
                {{ __('Notifications') }}
            </a>
        </div>
    </div>

    @php
        $statusLabels = [
            'created' => __('Created'),
            'booked' => __('Booked'),
            'picked_up' => __('Picked Up'),
            'in_transit' => __('In Transit'),
            'out_for_delivery' => __('Out for Delivery'),
            'delivered' => __('Delivered'),
            'delayed' => __('Delayed'),
            'exception' => __('Exception'),
            'pending' => __('Pending'),
        ];
    @endphp

    <form method="GET" action="{{ route('shipments.index') }}"
          class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
        <input type="text"
               name="search"
               value="{{ request('search') }}"
               placeholder="{{ __('Search shipment number (e.g., CT-2026-A001)...') }}"
               class="lg:col-span-2 rounded-lg border-slate-300 text-sm focus:border-slate-900 focus:ring-slate-900">

        <select name="status" class="rounded-lg border-slate-300 text-sm focus:border-slate-900 focus:ring-slate-900">
            <option value="">{{ __('All Statuses') }}</option>
            @foreach (['created', 'booked', 'picked_up', 'in_transit', 'out_for_delivery', 'delivered', 'delayed', 'exception'] as $st)
                <option value="{{ strtoupper($st) }}" @selected(strtolower((string) request('status')) === $st)>
                    {{ $statusLabels[$st] ?? ucwords(str_replace('_', ' ', $st)) }}
                </option>
            @endforeach
        </select>

        <select name="group_code" class="rounded-lg border-slate-300 text-sm focus:border-slate-900 focus:ring-slate-900">
            <option value="">{{ __('All Groups') }}</option>
            @foreach (['A' => 12, 'B' => 18, 'C' => 24] as $gCode => $gHours)
                <option value="{{ $gCode }}" @selected(strtoupper((string) request('group_code')) === $gCode)>
                    {{ __('Group :code (:hoursh)', ['code' => $gCode, 'hours' => $gHours]) }}
                </option>
            @endforeach
        </select>

        <select name="delay_status" class="rounded-lg border-slate-300 text-sm focus:border-slate-900 focus:ring-slate-900">
            <option value="">{{ __('All SLA States') }}</option>
            <option value="on_time" @selected(request('delay_status') === 'on_time')>{{ __('On Time') }}</option>
            <option value="delayed" @selected(request('delay_status') === 'delayed')>{{ __('Delayed') }}</option>
        </select>

        <div class="flex items-center gap-2">
            <select name="sort" class="flex-1 rounded-lg border-slate-300 text-sm focus:border-slate-900 focus:ring-slate-900">
                <option value="latest" @selected(($sortKey ?? 'latest') === 'latest')>{{ __('Sort: Latest') }}</option>
                <option value="shipment_number" @selected(($sortKey ?? '') === 'shipment_number')>{{ __('Sort: Shipment #') }}</option>
                <option value="expected_arrival_at" @selected(($sortKey ?? '') === 'expected_arrival_at')>{{ __('Sort: Expected Arrival') }}</option>
                <option value="delay_hours" @selected(($sortKey ?? '') === 'delay_hours')>{{ __('Sort: Delay Hours') }}</option>
            </select>

            <button type="submit"
                    class="px-4 py-2 rounded-lg bg-slate-950 text-white text-sm font-medium hover:bg-slate-800 cursor-pointer shrink-0">
                {{ __('Filter') }}
            </button>

            @if (request()->hasAny(['search', 'status', 'group_code', 'delay_status', 'carrier_id', 'sort']))
                <a href="{{ route('shipments.index') }}"
                   class="px-3 py-2 rounded-lg border border-slate-300 text-xs font-medium text-slate-700 hover:bg-slate-50 shrink-0">
                    {{ __('Reset') }}
                </a>
            @endif
        </div>
    </form>

    <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="px-5 py-3.5">{{ __('Shipment #') }}</th>
                        <th class="px-5 py-3.5">{{ __('Carrier') }}</th>
                        <th class="px-5 py-3.5">{{ __('Status') }}</th>
                        <th class="px-5 py-3.5">{{ __('SLA Group') }}</th>
                        <th class="px-5 py-3.5">{{ __('SLA Status') }}</th>
                        <th class="px-5 py-3.5 text-right">{{ __('Details') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($shipments as $shipment)
                        @php
                            $eval = $slaEvaluations[$shipment->id] ?? $slaService->evaluate($shipment);
                            $rawStatus = strtolower((string) ($shipment->current_status ?? 'pending'));
                            $statusText = $statusLabels[$rawStatus] ?? ucwords(str_replace('_', ' ', $rawStatus));
                            $slaLabel = (string) ($eval['label'] ?? '');
                            if (preg_match('/^Delayed\s*\(\+(\d+)h\)$/i', $slaLabel, $m)) {
                                $slaText = __('Delayed +:hoursh', ['hours' => $m[1]]);
                            } elseif (strcasecmp($slaLabel, 'On Track') === 0) {
                                $slaText = __('On Track');
                            } else {
                                $slaText = $slaLabel;
                            }
                        @endphp
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-5 py-4 font-semibold text-slate-900">
                                {{ $shipment->shipment_number ?? ('CT-' . $shipment->id) }}
                            </td>
                            <td class="px-5 py-4 text-slate-700">
                                {{ $shipment->carrier?->name ?? '-' }}
                            </td>
                            <td class="px-5 py-4">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-slate-100 text-slate-800">
                                    {{ $statusText }}
                                </span>
                            </td>
                            <td class="px-5 py-4 text-slate-700">
                                {{ __('Group :code (:hoursh)', ['code' => $eval['group_code'], 'hours' => $eval['threshold_hours']]) }}
                            </td>
                            <td class="px-5 py-4">
                                @if ($eval['is_breached'])
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-rose-100 text-rose-700">
                                        {{ $slaText }}
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-700">
                                        {{ $slaText }}
                                    </span>
                                @endif
                            </td>
                            <td class="px-5 py-4 text-right">
                                <a href="{{ route('shipments.show', $shipment) }}"
                                   class="inline-flex items-center px-3.5 py-1.5 rounded-lg bg-slate-950 text-white text-xs font-medium hover:bg-slate-800">
                                    {{ __('Timeline') }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-5 py-8 text-center text-slate-500">
                                {{ __('No shipments found.') }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if ($shipments->hasPages())
            <div class="px-5 py-3 border-t border-slate-200 bg-slate-50">
                {{ $shipments->links() }}
            </div>
        @endif
    </div>
</div>
@endsection
