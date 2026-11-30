@extends('layouts.app')

@section('title', __('Create Shipment'))
@section('page-title', __('Create Shipment'))

@section('content')
@php
    $oldItems = old('items');
    if (! is_array($oldItems) || count($oldItems) === 0) {
        $oldItems = [
            ['item_name' => '', 'sku' => '', 'quantity' => 1, 'weight_kg' => '', 'declared_value' => ''],
        ];
    }
@endphp

<div class="space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <h1 class="text-2xl font-bold text-slate-900">{{ __('Create New Shipment') }}</h1>
            <p class="text-sm text-slate-500">
                {{ __('Register a maritime shipment, assign SLA group thresholds, and attach cargo items.') }}
            </p>
        </div>

        <a href="{{ route('shipments.index') }}"
           class="inline-flex items-center px-4 py-2 rounded-lg border border-slate-300 bg-white text-sm font-medium text-slate-700 hover:bg-slate-50 shrink-0">
            &larr; {{ __('Back to List') }}
        </a>
    </div>

    <form method="POST" action="{{ route('shipments.store') }}" class="space-y-6">
        @csrf

        {{-- Shipment & Route Information --}}
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6 space-y-5">
            <div>
                <h2 class="text-base font-semibold text-slate-900">{{ __('Shipment & Route Details') }}</h2>
                <p class="text-xs text-slate-500">{{ __('Specify shipment identity, customer owner, carrier, port route, and SLA group.') }}</p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="shipment_number" class="block text-xs font-semibold text-slate-700 mb-1">
                        {{ __('Shipment Number') }} <span class="text-rose-600">*</span>
                    </label>
                    <input type="text"
                           id="shipment_number"
                           name="shipment_number"
                           value="{{ old('shipment_number') }}"
                           required
                           maxlength="50"
                           placeholder="{{ __('Example: CT-2026-A002') }}"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm uppercase focus:border-slate-900 focus:outline-none">
                </div>

                <div>
                    <label for="customer_id" class="block text-xs font-semibold text-slate-700 mb-1">
                        {{ __('Customer') }} <span class="text-rose-600">*</span>
                    </label>
                    <select id="customer_id" name="customer_id" required
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        <option value="">{{ __('-- Select Customer --') }}</option>
                        @foreach ($customers as $customer)
                            <option value="{{ $customer->id }}" @selected((string) old('customer_id') === (string) $customer->id)>
                                {{ $customer->name }} ({{ $customer->email }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="carrier_id" class="block text-xs font-semibold text-slate-700 mb-1">
                        {{ __('Carrier') }} <span class="text-rose-600">*</span>
                    </label>
                    <select id="carrier_id" name="carrier_id" required
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        <option value="">{{ __('-- Select Carrier --') }}</option>
                        @foreach ($carriers as $carrier)
                            <option value="{{ $carrier->id }}" @selected((string) old('carrier_id') === (string) $carrier->id)>
                                {{ $carrier->code }} — {{ $carrier->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="group_code" class="block text-xs font-semibold text-slate-700 mb-1">
                        {{ __('SLA Group') }} <span class="text-rose-600">*</span>
                    </label>
                    <select id="group_code" name="group_code" required
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        @foreach ($groupThresholds as $code => $hours)
                            <option value="{{ $code }}" @selected(old('group_code', 'A') === $code)>
                                {{ __('Group :code (:hoursh Threshold)', ['code' => $code, 'hours' => $hours]) }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="origin_location_id" class="block text-xs font-semibold text-slate-700 mb-1">
                        {{ __('Origin Port') }} <span class="text-rose-600">*</span>
                    </label>
                    <select id="origin_location_id" name="origin_location_id" required
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        <option value="">{{ __('-- Select Origin Port --') }}</option>
                        @foreach ($locations as $loc)
                            <option value="{{ $loc->id }}" @selected((string) old('origin_location_id') === (string) $loc->id)>
                                {{ $loc->code }} — {{ $loc->name }} ({{ $loc->city ? $loc->city . ', ' : '' }}{{ $loc->country }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="destination_location_id" class="block text-xs font-semibold text-slate-700 mb-1">
                        {{ __('Destination Port') }} <span class="text-rose-600">*</span>
                    </label>
                    <select id="destination_location_id" name="destination_location_id" required
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        <option value="">{{ __('-- Select Destination Port --') }}</option>
                        @foreach ($locations as $loc)
                            <option value="{{ $loc->id }}" @selected((string) old('destination_location_id') === (string) $loc->id)>
                                {{ $loc->code }} — {{ $loc->name }} ({{ $loc->city ? $loc->city . ', ' : '' }}{{ $loc->country }})
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>

        {{-- Cargo & Schedule Information --}}
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6 space-y-5">
            <div>
                <h2 class="text-base font-semibold text-slate-900">{{ __('Cargo & Schedule Details') }}</h2>
                <p class="text-xs text-slate-500">{{ __('Enter cargo specifications and planned departure/arrival schedule for SLA monitoring.') }}</p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label for="cargo_type" class="block text-xs font-semibold text-slate-700 mb-1">
                        {{ __('Cargo Type') }} <span class="text-rose-600">*</span>
                    </label>
                    <input type="text"
                           id="cargo_type"
                           name="cargo_type"
                           value="{{ old('cargo_type') }}"
                           required
                           maxlength="100"
                           placeholder="{{ __('Example: General Maritime Cargo') }}"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                </div>

                <div>
                    <label for="weight_kg" class="block text-xs font-semibold text-slate-700 mb-1">
                        {{ __('Weight (kg)') }} <span class="text-rose-600">*</span>
                    </label>
                    <input type="number"
                           step="0.01"
                           min="0.01"
                           id="weight_kg"
                           name="weight_kg"
                           value="{{ old('weight_kg') }}"
                           required
                           placeholder="1500.00"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                </div>

                <div>
                    <label for="volume_m3" class="block text-xs font-semibold text-slate-700 mb-1">
                        {{ __('Volume (m³) (Optional)') }}
                    </label>
                    <input type="number"
                           step="0.001"
                           min="0"
                           id="volume_m3"
                           name="volume_m3"
                           value="{{ old('volume_m3') }}"
                           placeholder="28.500"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                </div>

                <div>
                    <label for="expected_departure_at" class="block text-xs font-semibold text-slate-700 mb-1">
                        {{ __('Expected Departure (Optional)') }}
                    </label>
                    <input type="datetime-local"
                           id="expected_departure_at"
                           name="expected_departure_at"
                           value="{{ old('expected_departure_at') }}"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                </div>

                <div>
                    <label for="expected_arrival_at" class="block text-xs font-semibold text-slate-700 mb-1">
                        {{ __('Expected Arrival (Optional)') }}
                    </label>
                    <input type="datetime-local"
                           id="expected_arrival_at"
                           name="expected_arrival_at"
                           value="{{ old('expected_arrival_at') }}"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                </div>

                <div>
                    <label for="estimated_arrival_at" class="block text-xs font-semibold text-slate-700 mb-1">
                        {{ __('Estimated Arrival (ETA) (Optional)') }}
                    </label>
                    <input type="datetime-local"
                           id="estimated_arrival_at"
                           name="estimated_arrival_at"
                           value="{{ old('estimated_arrival_at') }}"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                </div>
            </div>
        </div>

        {{-- Cargo Items --}}
        <div class="bg-white rounded-xl border border-slate-200 shadow-sm p-6 space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <div>
                    <h2 class="text-base font-semibold text-slate-900">{{ __('Cargo Items') }}</h2>
                    <p class="text-xs text-slate-500">{{ __('Add itemized cargo entries to be recorded with this shipment.') }}</p>
                </div>
                <button type="button"
                        id="add-cargo-item-btn"
                        class="inline-flex items-center px-3 py-1.5 rounded-lg border border-slate-300 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-50 cursor-pointer self-start sm:self-auto">
                    + {{ __('Add Cargo Item') }}
                </button>
            </div>

            <div id="cargo-items-container" class="space-y-3">
                @foreach ($oldItems as $idx => $item)
                    <div class="cargo-item-row rounded-xl border border-slate-200 bg-slate-50/60 p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">
                        <div class="lg:col-span-4">
                            <label class="block text-xs font-medium text-slate-700 mb-1">{{ __('Item Name') }}</label>
                            <input type="text"
                                   name="items[{{ $idx }}][item_name]"
                                   value="{{ $item['item_name'] ?? '' }}"
                                   maxlength="150"
                                   placeholder="{{ __('Example: Green Coffee Beans') }}"
                                   class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        </div>
                        <div class="lg:col-span-2">
                            <label class="block text-xs font-medium text-slate-700 mb-1">{{ __('SKU') }}</label>
                            <input type="text"
                                   name="items[{{ $idx }}][sku]"
                                   value="{{ $item['sku'] ?? '' }}"
                                   maxlength="60"
                                   placeholder="SKU-001"
                                   class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        </div>
                        <div class="lg:col-span-2">
                            <label class="block text-xs font-medium text-slate-700 mb-1">{{ __('Quantity') }}</label>
                            <input type="number"
                                   min="1"
                                   name="items[{{ $idx }}][quantity]"
                                   value="{{ $item['quantity'] ?? 1 }}"
                                   class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        </div>
                        <div class="lg:col-span-2">
                            <label class="block text-xs font-medium text-slate-700 mb-1">{{ __('Weight (kg)') }}</label>
                            <input type="number"
                                   step="0.01"
                                   min="0"
                                   name="items[{{ $idx }}][weight_kg]"
                                   value="{{ $item['weight_kg'] ?? '' }}"
                                   placeholder="0.00"
                                   class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                        </div>
                        <div class="lg:col-span-2 flex items-end gap-2">
                            <div class="flex-1">
                                <label class="block text-xs font-medium text-slate-700 mb-1">{{ __('Declared Value') }}</label>
                                <input type="number"
                                       step="0.01"
                                       min="0"
                                       name="items[{{ $idx }}][declared_value]"
                                       value="{{ $item['declared_value'] ?? '' }}"
                                       placeholder="0.00"
                                       class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                            </div>
                            <button type="button"
                                    class="remove-cargo-item-btn px-2.5 py-2 rounded-lg border border-rose-200 bg-white text-xs font-medium text-rose-600 hover:bg-rose-50 cursor-pointer"
                                    title="{{ __('Remove Item') }}">
                                &times;
                            </button>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="flex items-center justify-end gap-3">
            <a href="{{ route('shipments.index') }}"
               class="px-5 py-2.5 rounded-lg border border-slate-300 bg-white text-sm font-medium text-slate-700 hover:bg-slate-50">
                {{ __('Cancel') }}
            </a>
            <button type="submit"
                    class="px-6 py-2.5 rounded-lg bg-slate-950 text-white text-sm font-semibold hover:bg-slate-800 cursor-pointer">
                {{ __('Save Shipment') }}
            </button>
        </div>
    </form>
</div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const container = document.getElementById('cargo-items-container');
        const addBtn = document.getElementById('add-cargo-item-btn');
        if (!container || !addBtn) return;

        let nextIndex = container.querySelectorAll('.cargo-item-row').length;

        const bindRemoveButtons = () => {
            container.querySelectorAll('.remove-cargo-item-btn').forEach(function (btn) {
                btn.onclick = function () {
                    const rows = container.querySelectorAll('.cargo-item-row');
                    const row = btn.closest('.cargo-item-row');
                    if (!row) return;
                    if (rows.length > 1) {
                        row.remove();
                    } else {
                        row.querySelectorAll('input').forEach(function (inp) {
                            inp.value = inp.name.includes('[quantity]') ? '1' : '';
                        });
                    }
                };
            });
        };

        addBtn.addEventListener('click', function () {
            const idx = nextIndex++;
            const row = document.createElement('div');
            row.className = 'cargo-item-row rounded-xl border border-slate-200 bg-slate-50/60 p-4 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end';
            row.innerHTML = `
                <div class="lg:col-span-4">
                    <label class="block text-xs font-medium text-slate-700 mb-1">{{ __('Item Name') }}</label>
                    <input type="text" name="items[${idx}][item_name]" maxlength="150" placeholder="{{ __('Example: Green Coffee Beans') }}" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                </div>
                <div class="lg:col-span-2">
                    <label class="block text-xs font-medium text-slate-700 mb-1">{{ __('SKU') }}</label>
                    <input type="text" name="items[${idx}][sku]" maxlength="60" placeholder="SKU-001" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                </div>
                <div class="lg:col-span-2">
                    <label class="block text-xs font-medium text-slate-700 mb-1">{{ __('Quantity') }}</label>
                    <input type="number" min="1" name="items[${idx}][quantity]" value="1" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                </div>
                <div class="lg:col-span-2">
                    <label class="block text-xs font-medium text-slate-700 mb-1">{{ __('Weight (kg)') }}</label>
                    <input type="number" step="0.01" min="0" name="items[${idx}][weight_kg]" placeholder="0.00" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                </div>
                <div class="lg:col-span-2 flex items-end gap-2">
                    <div class="flex-1">
                        <label class="block text-xs font-medium text-slate-700 mb-1">{{ __('Declared Value') }}</label>
                        <input type="number" step="0.01" min="0" name="items[${idx}][declared_value]" placeholder="0.00" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm focus:border-slate-900 focus:outline-none">
                    </div>
                    <button type="button" class="remove-cargo-item-btn px-2.5 py-2 rounded-lg border border-rose-200 bg-white text-xs font-medium text-rose-600 hover:bg-rose-50 cursor-pointer" title="{{ __('Remove Item') }}">&times;</button>
                </div>
            `;
            container.appendChild(row);
            bindRemoveButtons();
        });

        bindRemoveButtons();
    });
</script>
@endpush
