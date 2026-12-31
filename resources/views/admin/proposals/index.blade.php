@extends('components.layouts.app')

@section('content')
<div class="py-6">
    {{-- Minimal side gutters so the wide table shows as many columns as possible. --}}
    <div class="max-w-10xl mx-auto" style="padding-left: 0.5rem; padding-right: 0.5rem;">
        <!-- Header -->
        <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg mb-6">
            <div class="p-6 bg-white border-b border-gray-200">
                <div class="flex justify-between items-center">
                    <div>
                        <h2 class="text-2xl font-semibold text-gray-900">Proposals Management</h2>
                        <a href="{{ route('admin.proposals.grid') }}" class="text-xs text-blue-600 hover:text-blue-800">Try the new grid view</a>
                    </div>
                    {{-- Totals per status; click one to filter the list by it. --}}
                    @php
                        $countClasses = [
                            'open'    => 'bg-blue-100 text-blue-800',
                            'closed'  => 'bg-gray-200 text-gray-800',
                            'closed_no_activity' => 'bg-red-100 text-red-800',
                            'on_hold' => 'bg-yellow-100 text-yellow-800',
                        ];
                    @endphp
                    <div class="flex items-center gap-3">
                        @foreach(\App\Models\Proposal::STATUSES as $statusValue => $statusLabel)
                            <a href="{{ route('admin.proposals.index', request('status') === $statusValue ? [] : ['status' => $statusValue]) }}"
                               title="{{ request('status') === $statusValue ? 'Show all' : 'Show only ' . $statusLabel }}"
                               class="flex flex-col items-center px-4 py-2 rounded-lg {{ $countClasses[$statusValue] ?? 'bg-gray-100 text-gray-800' }}"
                               style="min-width: 6rem; {{ request('status') === $statusValue ? 'box-shadow: 0 0 0 2px currentColor;' : '' }}">
                                <span class="text-2xl font-semibold leading-tight">{{ $statusCounts[$statusValue] ?? 0 }}</span>
                                <span class="text-xs font-medium uppercase text-center">{{ $statusLabel }}</span>
                            </a>
                        @endforeach
                    </div>
                    <button type="button" onclick="pnForm.openCreate()"
                            class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded">
                        Add New Proposal
                    </button>
                </div>
            </div>
        </div>

        <!-- Flash Messages -->
        @if(session('error'))
            <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-6">
                {{ session('error') }}
            </div>
        @endif
        @if(session('success'))
            <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-6">
                {{ session('success') }}
            </div>
        @endif

        @php
            $filterParams = ['search', 'job_type', 'submission_date', 'status', 'project', 'gc', 'other_gc',
                             'result_gc', 'result_art', 'notes', 'responded'];
            // Empty while follow-ups are switched off (see Proposal::FOLLOW_UPS_ENABLED)
            $followUps = \App\Models\Proposal::FOLLOW_UPS_ENABLED
                ? ['first' => 'Follow-Up 1', 'second' => 'Follow-Up 2', 'third' => 'Follow-Up 3', 'fourth' => 'Follow-Up 4']
                : [];
        @endphp

        {{-- Spreadsheet-style table: one line per proposal, a filter under each column header.
             Scoped CSS because the compiled Tailwind bundle may not include every utility needed. --}}
        <style>
            .proposal-table th, .proposal-table td { white-space: nowrap; padding-left: 0.5rem; padding-right: 0.5rem; }
            .proposal-table tbody { font-size: 0.75rem; line-height: 1rem; }
            .proposal-table tbody td { padding-top: 0.375rem; padding-bottom: 0.375rem; }
            .proposal-table .col-filter input,
            .proposal-table .col-filter select { width: 100%; min-width: 6rem; font-size: 0.75rem; padding: 0.25rem 0.5rem; border: 1px solid #d1d5db; border-radius: 0.25rem; background: #fff; font-weight: normal; text-transform: none; letter-spacing: normal; }
            .proposal-table .col-filter select { padding-right: 1.75rem; }
            .proposal-table .cell-truncate { display: block; overflow: hidden; text-overflow: ellipsis; }
            /* Responded filter: small segmented control next to the submitted-date filter. */
            .proposal-table .responded-toggle { display: inline-flex; border: 1px solid #d1d5db; border-radius: 0.25rem; overflow: hidden; background: #fff; flex-shrink: 0; }
            .proposal-table .responded-toggle button { display: inline-flex; align-items: center; justify-content: center; height: 1.6rem; min-width: 1.6rem; padding: 0 0.35rem; font-size: 0.7rem; font-weight: 500; color: #4b5563; text-transform: none; letter-spacing: normal; }
            .proposal-table .responded-toggle button + button { border-left: 1px solid #d1d5db; }
            .proposal-table .responded-toggle button:hover { background: #f3f4f6; }
            .proposal-table .responded-toggle button.is-active { background: #dbeafe; color: #1e40af; }
            .proposal-table .responded-toggle .dot { width: 0.6rem; height: 0.6rem; border-radius: 9999px; }
            .proposal-table .responded-toggle .dot-green { background: #22c55e; }
            .proposal-table .responded-toggle .dot-red { background: #ef4444; }
            /* "Filter" button in the Actions column's filter cell; highlighted while there are unapplied changes. */
            .proposal-table .filter-apply { display: inline-flex; align-items: center; gap: 0.25rem; padding: 0.25rem 0.6rem; font-size: 0.75rem; font-weight: 500; text-transform: none; letter-spacing: normal; color: #1d4ed8; background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 0.25rem; }
            .proposal-table .filter-apply:hover { background: #dbeafe; }
            .proposal-table .filter-apply.is-dirty { color: #fff; background: #2563eb; border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.25); }
            /* Project / GC show their full text and may wrap onto extra lines. */
            .proposal-table td.cell-wrap { white-space: normal; max-width: 22rem; word-break: break-word; }
            /* Actions column stays pinned to the right while the table scrolls sideways. */
            /* Project sticks to the left edge once scrolled to it; Actions stays pinned right. */
            .proposal-table .col-project,
            .proposal-table .col-actions { position: sticky; z-index: 1; background: #fff; }
            .proposal-table .col-project { left: 0; box-shadow: 4px 0 6px -4px rgba(0, 0, 0, 0.15); }
            .proposal-table .col-actions { right: 0; box-shadow: -4px 0 6px -4px rgba(0, 0, 0, 0.15); }
            .proposal-table thead tr:first-child .col-project,
            .proposal-table thead tr:first-child .col-actions { background: #f9fafb; }
            .proposal-table thead tr.col-filter .col-project,
            .proposal-table thead tr.col-filter .col-actions { background: #f3f4f6; }
            .proposal-table tbody tr:hover .col-project,
            .proposal-table tbody tr:hover .col-actions { background: #f9fafb; }
        </style>

        {{-- Filter form: has no visible fields of its own; the column filters in the table header
             attach to it via form="proposalFilters". The off-screen submit button lets Enter in a
             text filter submit (implicit submission needs a submit button when there are several inputs). --}}
        <form id="proposalFilters" method="GET" action="{{ route('admin.proposals.index') }}">
            @if(request('sort_by'))
                <input type="hidden" name="sort_by" value="{{ request('sort_by') }}">
                <input type="hidden" name="sort_direction" value="{{ request('sort_direction', 'desc') }}">
            @endif
            <button type="submit" tabindex="-1" aria-hidden="true" style="position: absolute; left: -9999px;">Filter</button>
        </form>
        <script>
            // Filters are only applied by the "Filter" button; this just tracks unapplied changes.
            window.pnFilters = {
                markDirty() {
                    document.querySelectorAll('[data-filter-apply]').forEach(b => b.classList.add('is-dirty'));
                },
                setResponded(button) {
                    document.querySelector('[data-responded-input]').value = button.dataset.responded;
                    button.parentElement.querySelectorAll('button').forEach(b => b.classList.toggle('is-active', b === button));
                    this.markDirty();
                },
            };
            document.addEventListener('DOMContentLoaded', () => {
                document.querySelectorAll('[form="proposalFilters"]:not([type="hidden"]):not(button)').forEach(el => {
                    el.addEventListener(el.tagName === 'SELECT' || el.type === 'date' ? 'change' : 'input', () => pnFilters.markDirty());
                });
            });
        </script>

        <!-- Results Summary -->
        @if(request()->hasAny($filterParams))
            <div class="bg-blue-50 border border-blue-200 px-4 py-3 rounded mb-6 flex items-center justify-between gap-4">
                <p class="text-blue-800">
                    Showing {{ $proposals->total() }} filtered result(s)
                </p>
                <a href="{{ route('admin.proposals.index') }}"
                   class="bg-gray-300 hover:bg-gray-400 text-gray-800 font-bold py-1.5 px-4 rounded text-sm">
                    Clear filters
                </a>
            </div>
        @endif

        <!-- Proposals Table -->
        <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg"
             x-data="{
                selected: [],
                bulkEditOpen: false,
                toggleAll(event) {
                    this.selected = event.target.checked
                        ? Array.from(document.querySelectorAll('[data-row-checkbox]')).map(cb => cb.value)
                        : [];
                },
                get allSelected() {
                    const boxes = document.querySelectorAll('[data-row-checkbox]');
                    return boxes.length > 0 && this.selected.length === boxes.length;
                },
             }">
            <!-- Bulk action toolbar -->
            <div x-show="selected.length > 0" x-cloak
                 class="flex flex-wrap items-center justify-between gap-4 px-4 py-3 bg-blue-50 border-b border-blue-200">
                <span class="text-sm font-medium text-blue-800">
                    <span x-text="selected.length"></span> selected
                </span>
                <div class="flex items-center gap-3">
                    <button type="button" @click="selected = []" class="text-sm text-gray-600 hover:text-gray-900">
                        Clear
                    </button>
                    <button type="button" @click="bulkEditOpen = true"
                            class="inline-flex items-center gap-1.5 px-4 py-1.5 rounded-md bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                        </svg>
                        Edit
                    </button>
                </div>
            </div>

            <!-- Bulk edit popup: only fields changed from "Keep current" are applied -->
            <div x-show="bulkEditOpen" x-cloak class="fixed inset-0 z-50 overflow-y-auto"
                 @keydown.escape.window="bulkEditOpen = false">
                <div class="fixed inset-0 bg-black opacity-50" @click="bulkEditOpen = false"></div>
                <form method="POST" action="{{ route('admin.proposals.bulk-update') }}"
                      class="relative bg-white rounded-lg shadow-xl mx-auto mt-24 w-full max-w-md">
                    @csrf
                    <template x-for="id in selected" :key="id">
                        <input type="hidden" name="ids[]" :value="id">
                    </template>
                    <div class="flex items-center justify-between px-5 py-3 border-b border-gray-200">
                        <h3 class="text-base font-semibold text-gray-900">
                            Edit <span x-text="selected.length"></span> proposal<span x-show="selected.length !== 1">s</span>
                        </h3>
                        <button type="button" @click="bulkEditOpen = false" class="text-gray-400 hover:text-gray-600 text-xl leading-none">&times;</button>
                    </div>
                    <div class="p-5 space-y-4">
                        <div>
                            <label for="bulk_status" class="block text-sm font-medium text-gray-700 mb-1">Status</label>
                            <select id="bulk_status" name="status" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-md bg-white">
                                <option value="">— Keep current —</option>
                                @foreach(\App\Models\Proposal::STATUSES as $statusValue => $statusLabel)
                                    <option value="{{ $statusValue }}">{{ $statusLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                        @foreach(['result_gc' => 'GC Result', 'result_art' => 'ART Result'] as $resultField => $resultLabel)
                            <div>
                                <label for="bulk_{{ $resultField }}" class="block text-sm font-medium text-gray-700 mb-1">{{ $resultLabel }}</label>
                                <select id="bulk_{{ $resultField }}" name="{{ $resultField }}" class="w-full px-3 py-2 text-sm border border-gray-300 rounded-md bg-white">
                                    <option value="">— Keep current —</option>
                                    <option value="pending">Pending</option>
                                    <option value="win">Win</option>
                                    <option value="loss">Loss</option>
                                </select>
                            </div>
                        @endforeach
                    </div>
                    <div class="flex justify-end gap-3 px-5 py-3 border-t border-gray-200">
                        <button type="button" @click="bulkEditOpen = false"
                                class="px-4 py-2 rounded-md bg-gray-200 hover:bg-gray-300 text-gray-800 text-sm font-medium">
                            Cancel
                        </button>
                        <button type="submit" class="px-4 py-2 rounded-md bg-blue-600 hover:bg-blue-700 text-white text-sm font-medium">
                            Apply to selected
                        </button>
                    </div>
                </form>
            </div>

            <div class="overflow-x-auto">
                <table class="proposal-table min-w-full divide-y divide-gray-200">
                    <thead class="bg-gray-50">
                        <tr class="text-left text-xs font-medium text-gray-500 uppercase tracking-wider">
                            <th class="px-3 py-3" style="width: 2rem;">
                                <input type="checkbox" title="Select all on this page"
                                       :checked="allSelected" @change="toggleAll($event)"
                                       class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                            </th>
                            <th class="px-3 py-3">@include('admin.proposals.partials.sort-header', ['field' => 'submission_date', 'label' => 'Submitted Date'])</th>
                            <th class="px-3 py-3">@include('admin.proposals.partials.sort-header', ['field' => 'status', 'label' => 'Status'])</th>
                            <th class="px-3 py-3">@include('admin.proposals.partials.sort-header', ['field' => 'job_number', 'label' => 'Project #'])</th>
                            <th class="col-project px-3 py-3">Project</th>
                            <th class="px-3 py-3">Type</th>
                            <th class="px-3 py-3">@include('admin.proposals.partials.sort-header', ['field' => 'gc', 'label' => 'GC'])</th>
                            <th class="px-3 py-3">Other GCs</th>
                            <th class="px-3 py-3">@include('admin.proposals.partials.sort-header', ['field' => 'price_original', 'label' => 'ARTELYE Price'])</th>
                            <th class="px-3 py-3">@include('admin.proposals.partials.sort-header', ['field' => 'price_ve', 'label' => 'ARTELYE VE Price'])</th>
                            <th class="px-3 py-3">@include('admin.proposals.partials.sort-header', ['field' => 'gc_price', 'label' => 'GC Price'])</th>
                            @foreach($followUps as $nth => $label)
                                <th class="px-3 py-3">@include('admin.proposals.partials.sort-header', ['field' => "{$nth}_follow_up_date", 'label' => $label])</th>
                            @endforeach
                            <th class="px-3 py-3">@include('admin.proposals.partials.sort-header', ['field' => 'result_gc', 'label' => 'GC Result'])</th>
                            <th class="px-3 py-3">@include('admin.proposals.partials.sort-header', ['field' => 'result_art', 'label' => 'ART Result'])</th>
                            <th class="px-3 py-3">Proposal</th>
                            <th class="col-actions px-3 py-3 text-right">Actions</th>
                        </tr>
                        {{-- Column filters: nothing applies until "Filter" is clicked (or Enter in a text filter). --}}
                        <tr class="col-filter bg-gray-100">
                            <th class="px-3 py-2"></th>
                            <th class="px-3 py-2">
                                <div style="display: flex; gap: 0.25rem; align-items: center;">
                                    <input type="date" name="submission_date" form="proposalFilters" value="{{ request('submission_date') }}">
                                    {{-- Compact responded filter matching the date colour: All / green = responded / red = not responded.
                                         The buttons only set the hidden input; it's sent with the other filters. --}}
                                    <input type="hidden" name="responded" form="proposalFilters" value="{{ request('responded') }}" data-responded-input>
                                    <div class="responded-toggle">
                                        @foreach(['' => ['All', 'All'], 'yes' => ['', 'Responded'], 'no' => ['', 'Not responded']] as $respondedValue => [$respondedText, $respondedTitle])
                                            <button type="button" data-responded="{{ $respondedValue }}" onclick="pnFilters.setResponded(this)"
                                                    title="{{ $respondedTitle }}"
                                                    class="{{ (string) request('responded') === $respondedValue ? 'is-active' : '' }}">
                                                @if($respondedValue === '')
                                                    {{ $respondedText }}
                                                @else
                                                    <span class="dot {{ $respondedValue === 'yes' ? 'dot-green' : 'dot-red' }}"></span>
                                                @endif
                                            </button>
                                        @endforeach
                                    </div>
                                </div>
                            </th>
                            <th class="px-3 py-2">
                                <select name="status" form="proposalFilters">
                                    <option value="">All</option>
                                    @foreach(\App\Models\Proposal::STATUSES as $statusValue => $statusLabel)
                                        <option value="{{ $statusValue }}" {{ request('status') === $statusValue ? 'selected' : '' }}>{{ $statusLabel }}</option>
                                    @endforeach
                                </select>
                            </th>
                            <th class="px-3 py-2">
                                <input type="text" name="job_number" form="proposalFilters" value="{{ request('job_number') }}" placeholder="filter" style="width: 6rem;">
                            </th>
                            <th class="col-project px-3 py-2">
                                <input type="text" name="project" form="proposalFilters" value="{{ request('project') }}" placeholder="filter">
                            </th>
                            <th class="px-3 py-2">
                                <select name="job_type" form="proposalFilters">
                                    <option value="">All</option>
                                    <option value="MULTIUNIT" {{ request('job_type') == 'MULTIUNIT' ? 'selected' : '' }}>MU</option>
                                    <option value="NON MU" {{ request('job_type') == 'NON MU' ? 'selected' : '' }}>NON MU</option>
                                </select>
                            </th>
                            <th class="px-3 py-2">
                                <select name="gc" form="proposalFilters">
                                    <option value="">All</option>
                                    @foreach($gcOptions as $gcOption)
                                        <option value="{{ $gcOption }}" {{ request('gc') === $gcOption ? 'selected' : '' }}>{{ $gcOption }}</option>
                                    @endforeach
                                </select>
                            </th>
                            <th class="px-3 py-2">
                                <select name="other_gc" form="proposalFilters">
                                    <option value="">All</option>
                                    @foreach($otherGcOptions as $gcOption)
                                        <option value="{{ $gcOption }}" {{ request('other_gc') === $gcOption ? 'selected' : '' }}>{{ $gcOption }}</option>
                                    @endforeach
                                </select>
                            </th>
                            <th class="px-3 py-2"></th>
                            <th class="px-3 py-2"></th>
                            <th class="px-3 py-2"></th>
                            @foreach($followUps as $nth => $label)
                                <th class="px-3 py-2">
                                    <select name="{{ $nth }}_follow_up" form="proposalFilters">
                                        <option value="">All</option>
                                        <option value="yes" {{ request("{$nth}_follow_up") === 'yes' ? 'selected' : '' }}>Responded</option>
                                        <option value="no" {{ request("{$nth}_follow_up") === 'no' ? 'selected' : '' }}>No response</option>
                                        <option value="none" {{ request("{$nth}_follow_up") === 'none' ? 'selected' : '' }}>Not sent</option>
                                    </select>
                                </th>
                            @endforeach
                            @foreach(['result_gc', 'result_art'] as $resultField)
                                <th class="px-3 py-2">
                                    <select name="{{ $resultField }}" form="proposalFilters">
                                        <option value="">All</option>
                                        <option value="pending" {{ request($resultField) === 'pending' ? 'selected' : '' }}>Pending</option>
                                        <option value="win" {{ request($resultField) === 'win' ? 'selected' : '' }}>Win</option>
                                        <option value="loss" {{ request($resultField) === 'loss' ? 'selected' : '' }}>Loss</option>
                                    </select>
                                </th>
                            @endforeach
                            <th class="px-3 py-2">
                                <input type="text" name="notes" form="proposalFilters" value="{{ request('notes') }}" placeholder="filter">
                            </th>
                            <th class="col-actions px-3 py-2 text-right">
                                <button type="submit" form="proposalFilters" class="filter-apply" data-filter-apply title="Apply filters">
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" style="width: 0.875rem; height: 0.875rem;">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 4a1 1 0 011-1h16a1 1 0 011 1v2.586a1 1 0 01-.293.707l-6.414 6.414a1 1 0 00-.293.707V17l-4 4v-6.586a1 1 0 00-.293-.707L3.293 7.293A1 1 0 013 6.586V4z"></path>
                                    </svg>
                                    Filter
                                </button>
                            </th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-gray-200 text-gray-900">
                        @forelse($proposals as $proposal)
                            @php
                                $project = $proposal->project;
                                $otherGcNames = $project->other_gc ? array_keys($project->other_gc) : [];
                            @endphp
                            <tr class="hover:bg-gray-50" :class="selected.includes('{{ $proposal->id }}') ? 'bg-blue-50' : ''">
                                <td class="px-3 py-2">
                                    <input type="checkbox" data-row-checkbox value="{{ $proposal->id }}" x-model="selected"
                                           class="rounded border-gray-300 text-blue-600 focus:ring-blue-500">
                                </td>
                                <td class="px-3 py-2">
                                    {{-- Green = GC confirmed they received the proposal, red = not confirmed yet. --}}
                                    @if($proposal->submission_date)
                                        <span class="px-2 py-0.5 text-xs rounded {{ $proposal->responded === 'yes' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800' }}"
                                              title="{{ $proposal->responded === 'yes' ? 'GC confirmed receipt' : 'GC has not confirmed receipt' }}">
                                            {{ $proposal->submission_date->format('M d, Y') }}
                                        </span>
                                    @else
                                        <span class="text-gray-400">-</span>
                                    @endif
                                </td>
                                <td class="px-3 py-2">
                                    @include('admin.proposals.partials.status-badge', ['status' => $proposal->status])
                                </td>
                                <td class="px-3 py-2 whitespace-nowrap font-medium text-gray-900">
                                    {{ $proposal->job_number ?: '-' }}
                                </td>
                                <td class="col-project cell-wrap px-3 py-2 font-medium" style="min-width: 14rem;"
                                    title="{{ $proposal->job_number ? 'Job #' . $proposal->job_number : '' }}">
                                    {{ $project->name }}
                                </td>
                                <td class="px-3 py-2">
                                    @if($project->type === 'MULTIUNIT')
                                        <span class="px-2 py-0.5 text-xs font-medium rounded-full bg-purple-100 text-purple-800">MU</span>
                                    @elseif($project->type)
                                        <span class="px-2 py-0.5 text-xs font-medium rounded-full bg-blue-100 text-blue-800">NON MU</span>
                                    @else
                                        <span class="text-gray-400">-</span>
                                    @endif
                                </td>
                                <td class="cell-wrap px-3 py-2" style="min-width: 10rem;">
                                    {{ $project->gc ?: '-' }}
                                </td>
                                <td class="px-3 py-2">
                                    <span class="cell-truncate" style="max-width: 12rem;" title="{{ implode(', ', $otherGcNames) }}">
                                        {{ $otherGcNames ? implode(', ', $otherGcNames) : '-' }}
                                    </span>
                                </td>
                                <td class="px-3 py-2">
                                    {{ $proposal->price_original ? '$' . number_format($proposal->price_original, 2) : '-' }}
                                </td>
                                <td class="px-3 py-2">
                                    {{ $proposal->price_ve ? '$' . number_format($proposal->price_ve, 2) : '-' }}
                                </td>
                                <td class="px-3 py-2">
                                    {{ $proposal->gc_price ? '$' . number_format($proposal->gc_price, 2) : '-' }}
                                </td>
                                @foreach($followUps as $nth => $label)
                                    <td class="px-3 py-2">
                                        @include('admin.proposals.partials.follow-up-cell', [
                                            'date' => $proposal->{"{$nth}_follow_up_date"},
                                            'respond' => $proposal->{"{$nth}_follow_up_respond"},
                                            'attachment' => $proposal->{"{$nth}_follow_up_attachment"},
                                            'previewUrl' => route('admin.proposals.follow-up-preview', [$proposal, $loop->iteration]),
                                        ])
                                    </td>
                                @endforeach
                                <td class="px-3 py-2">
                                    @include('admin.proposals.partials.result-badge', ['result' => $proposal->result_gc])
                                </td>
                                <td class="px-3 py-2">
                                    @include('admin.proposals.partials.result-badge', ['result' => $proposal->result_art])
                                </td>
                                <td class="px-3 py-2">
                                    <button type="button" class="text-left hover:text-blue-700" data-notes-cell="{{ $proposal->id }}"
                                            onclick="pnNotes.open({{ $proposal->id }}, @js($proposal->project->name))">
                                        @include('admin.proposals.partials.notes-cell', ['proposal' => $proposal])
                                    </button>
                                </td>
                                <td class="col-actions px-3 py-2 text-right font-medium">
                                    <div class="flex justify-end space-x-1">
                                        <a href="{{ route('admin.proposals.show', $proposal) }}"
                                           class="inline-flex items-center justify-center w-8 h-8 text-blue-600 hover:text-blue-900 hover:bg-blue-50 rounded-full transition-colors"
                                           title="View">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                            </svg>
                                        </a>
                                        <a href="{{ route('admin.proposals.edit', $proposal) }}"
                                           onclick="event.preventDefault(); pnForm.openEdit(this.href)"
                                           class="inline-flex items-center justify-center w-8 h-8 text-indigo-600 hover:text-indigo-900 hover:bg-indigo-50 rounded-full transition-colors"
                                           title="Edit">
                                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                            </svg>
                                        </a>
                                        <form method="POST"
                                              action="{{ route('admin.proposals.destroy', $proposal) }}"
                                              class="inline"
                                              onsubmit="return confirm('Are you sure you want to delete this proposal?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                    class="inline-flex items-center justify-center w-8 h-8 text-red-600 hover:text-red-900 hover:bg-red-50 rounded-full transition-colors"
                                                    title="Delete">
                                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                                                </svg>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="20" class="px-6 py-4 text-center text-gray-500">
                                    No proposals found.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <!-- Pagination -->
            @if($proposals->hasPages())
                <div class="px-6 py-3 border-t border-gray-200">
                    {{ $proposals->withQueryString()->links() }}
                </div>
            @endif
        </div>
    </div>
</div>
@include('admin.proposals.partials.notes-modal')

@include('admin.proposals.partials.form-modal')

@include('admin.proposals.partials.email-preview-modal')
@endsection
