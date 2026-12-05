@extends('components.layouts.app')

@php
    use Illuminate\Support\Facades\Storage;
@endphp

@section('content')
<div class="py-12">
    <div class="max-w-6xl mx-auto sm:px-6 lg:px-8">
        <!-- Header -->
        <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg mb-6">
            <div class="p-6 bg-white border-b border-gray-200">
                <div class="flex justify-between items-center">
                    <h2 class="text-2xl font-semibold text-gray-900">Project Details</h2>
                    <div class="flex space-x-2">
                        @if($project->assignedTo && $project->status !== 'IN PROGRESS')
                            <button type="button"
                                    onclick="projectReopen.open(@js(route('admin.projects.reopen', $project)), @js($project->name), @js($project->assignedTo->name))"
                                    class="bg-amber-500 hover:bg-amber-600 text-white font-bold py-2 px-4 rounded">
                                Reopen
                            </button>
                        @endif
                        <a href="{{ route('admin.projects.edit', $project) }}"
                           class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded">
                            Edit Project
                        </a>
                        <a href="{{ route('admin.projects.index') }}" 
                           class="bg-gray-500 hover:bg-gray-700 text-white font-bold py-2 px-4 rounded">
                            Back to Projects
                        </a>
                    </div>
                </div>
            </div>
        </div>

        @if(session('success'))
            <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-6">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-6">{{ session('error') }}</div>
        @endif

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <!-- Project Information -->
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6">
                    <h3 class="text-lg font-semibold text-gray-900 mb-4">Project Information</h3>
                    
                    <div class="space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-500 uppercase tracking-wider">
                                Project Name
                            </label>
                            <p class="mt-1 text-lg text-gray-900">{{ $project->name }}</p>
                        </div>

                        @if($project->gc)
                        <div>
                            <label class="block text-sm font-medium text-gray-500 uppercase tracking-wider">
                                General Contractor
                            </label>
                            <p class="mt-1 text-lg text-gray-900">{{ $project->gc }}</p>
                            @if($project->primaryGC)
                                <div class="mt-2 space-y-1">
                                    @if($project->primaryGC->email)
                                    <p class="text-sm text-gray-600">
                                        <span class="font-medium text-gray-500">Email:</span>
                                        <a href="mailto:{{ $project->primaryGC->email }}" class="text-blue-600 hover:text-blue-800">{{ $project->primaryGC->email }}</a>
                                    </p>
                                    @endif
                                    @if($project->primaryGC->phone)
                                    <p class="text-sm text-gray-600">
                                        <span class="font-medium text-gray-500">Phone:</span>
                                        <a href="tel:{{ $project->primaryGC->phone }}" class="text-blue-600 hover:text-blue-800">{{ $project->primaryGC->formatted_phone }}</a>
                                    </p>
                                    @endif
                                </div>
                            @endif
                        </div>
                        @endif

                        @if($project->rfi)
                        <div>
                            <label class="block text-sm font-medium text-gray-500 uppercase tracking-wider">
                                RFI
                            </label>
                            <p class="mt-1 text-lg text-gray-900">{{ $project->rfi }}</p>
                        </div>
                        @endif

                        <div>
                            <label class="block text-sm font-medium text-gray-500 uppercase tracking-wider">
                                Status
                            </label>
                            <div class="mt-1">
                                @if($project->statusRecord)
                                    <span class="px-3 py-1 inline-flex text-sm leading-5 font-semibold rounded-full bg-{{ $project->getStatusColor() }}-100 text-{{ $project->getStatusColor() }}-800">
                                        {{ $project->status }}
                                    </span>
                                    @if($project->status === 'RFI REQUESTED')
                                        @if($project->rfi_request_date)
                                    
                                        <span class="text-gray-500 text-sm">
                                            Request date : {{ $project->rfi_request_date->format('M d, Y') }} 
                                        </span>
                                        @endif
                                        @if($project->rfi_due_date)
                                        <span class="text-gray-500 text-sm">
                                            Due date : {{ $project->rfi_due_date->format('M d, Y') }} 
                                        </span>
                                        @endif
                                    @endif
                                @else
                                    <span class="px-3 py-1 inline-flex text-sm leading-5 font-semibold rounded-full bg-gray-100 text-gray-800">
                                        No Status
                                    </span>
                                @endif
                            </div>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-500 uppercase tracking-wider">
                                Type
                            </label>
                            <div class="mt-1">
                                @if($project->typeRecord)
                                    <span class="px-3 py-1 inline-flex text-sm leading-5 font-semibold rounded-full bg-{{ $project->getTypeColor() }}-100 text-{{ $project->getTypeColor() }}-800">
                                        {{ $project->type }}
                                    </span>
                                @else
                                    <span class="px-3 py-1 inline-flex text-sm leading-5 font-semibold rounded-full bg-gray-100 text-gray-800">
                                        No Type
                                    </span>
                                @endif
                            </div>
                        </div>

                        @if($project->assignedTo)
                        <div>
                            <label class="block text-sm font-medium text-gray-500 uppercase tracking-wider">
                                Assigned To
                            </label>
                            <div class="mt-1 flex items-center">
                                <div class="h-10 w-10 rounded-full bg-blue-500 flex items-center justify-center text-white font-medium mr-3">
                                    {{ $project->assignedTo->initials() }}
                                </div>
                                <div>
                                    <p class="text-lg text-gray-900">{{ $project->assignedTo->name }}</p>
                                    <p class="text-sm text-gray-500">{{ ucfirst(str_replace('_', ' ', $project->assignedTo->role)) }}</p>
                                </div>
                            </div>
                        </div>
                        @endif

                        @if($project->web_link)
                        <div>
                            <label class="block text-sm font-medium text-gray-500 uppercase tracking-wider">
                                Web Link
                            </label>
                            <div class="mt-1">
                                <a href="{{ $project->web_link }}" 
                                   target="_blank" 
                                   class="text-blue-600 hover:text-blue-800 underline">
                                    {{ $project->web_link }}
                                </a>
                            </div>
                        </div>
                        @endif
                    </div>
                </div>
            </div>

            <!-- Dates and Timeline -->
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6">
                    <h3 class="text-lg font-semibold text-gray-900 mb-4">Timeline</h3>
                    
                    <div class="space-y-4">
                        @if($project->assigned_date)
                        <div>
                            <label class="block text-sm font-medium text-gray-500 uppercase tracking-wider">
                                Assigned Date
                            </label>
                            <p class="mt-1 text-lg text-gray-900">{{ $project->assigned_date->format('M d, Y') }}</p>
                        </div>
                        @endif

                        @if($project->due_date)
                        <div>
                            <label class="block text-sm font-medium text-gray-500 uppercase tracking-wider">
                                Due Date
                            </label>
                            <div class="mt-1">
                                <p class="text-lg {{ $project->isOverdue() ? 'text-red-600 font-semibold' : 'text-gray-900' }}">
                                    {{ $project->due_date->format('M d, Y') }}
                                </p>
                                @if($project->isOverdue())
                                    <p class="text-red-500 text-sm">Overdue by {{ abs($project->daysUntilDue()) }} days</p>
                                @elseif($project->daysUntilDue() !== null && $project->daysUntilDue() >= 0)
                                    <p class="text-gray-600 text-sm">
                                        @if($project->daysUntilDue() <= 7)
                                            <span class="text-yellow-600">Due in {{ $project->daysUntilDue() }} days</span>
                                        @else
                                            Due in {{ $project->daysUntilDue() }} days
                                        @endif
                                    </p>
                                @endif
                            </div>
                        </div>
                        @endif

                        <div>
                            <label class="block text-sm font-medium text-gray-500 uppercase tracking-wider">
                                Created
                            </label>
                            <p class="mt-1 text-lg text-gray-900">{{ $project->created_at->format('M d, Y \a\t g:i A') }}</p>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-500 uppercase tracking-wider">
                                Last Updated
                            </label>
                            <p class="mt-1 text-lg text-gray-900">{{ $project->updated_at->format('M d, Y \a\t g:i A') }}</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Other GCs Section -->
        @if($project->other_gc && count($project->other_gc) > 0)
        <div class="mt-6 bg-white overflow-hidden shadow-sm sm:rounded-lg">
            <div class="p-6">
                <h3 class="text-lg font-semibold text-gray-900 mb-4">Other General Contractors</h3>
                
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                    @foreach($project->other_gc as $gcName => $gcData)
                        @php($otherGcRecord = $project->otherGCs->firstWhere('name', $gcName))
                        <div class="bg-gray-50 p-4 rounded-lg border">
                            <h4 class="font-semibold text-gray-900 mb-3">{{ $gcName }}</h4>
                            <div class="space-y-2">
                                @if($otherGcRecord && $otherGcRecord->email)
                                <div>
                                    <label class="block text-sm font-medium text-gray-500">Email</label>
                                    <a href="mailto:{{ $otherGcRecord->email }}" class="text-sm text-blue-600 hover:text-blue-800 break-all">{{ $otherGcRecord->email }}</a>
                                </div>
                                @endif

                                @if($otherGcRecord && $otherGcRecord->phone)
                                <div>
                                    <label class="block text-sm font-medium text-gray-500">Phone</label>
                                    <a href="tel:{{ $otherGcRecord->phone }}" class="text-sm text-blue-600 hover:text-blue-800">{{ $otherGcRecord->formatted_phone }}</a>
                                </div>
                                @endif

                                @if(isset($gcData['due_date']) && $gcData['due_date'])
                                <div>
                                    <label class="block text-sm font-medium text-gray-500">Due Date</label>
                                    <p class="text-sm text-gray-900">{{ \Carbon\Carbon::parse($gcData['due_date'])->format('M d, Y') }}</p>
                                </div>
                                @endif
                                
                                @if(isset($gcData['web_link']) && $gcData['web_link'])
                                <div>
                                    <label class="block text-sm font-medium text-gray-500">Web Link</label>
                                    <a href="{{ $gcData['web_link'] }}" 
                                       target="_blank" 
                                       class="inline-flex items-center text-blue-600 hover:text-blue-800 text-sm break-all">
                                        <svg class="w-4 h-4 mr-1 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"></path>
                                        </svg>
                                        {{ $gcData['web_link'] }}
                                    </a>
                                </div>
                                @endif
                                
                                @if((!isset($gcData['due_date']) || !$gcData['due_date']) && (!isset($gcData['web_link']) || !$gcData['web_link']) && (!$otherGcRecord || (!$otherGcRecord->email && !$otherGcRecord->phone)))
                                <p class="text-sm text-gray-500">No additional details</p>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
        @endif

        <!-- Scope and Project Information -->
        @if($project->scope || $project->project_information)
        <div class="mt-6 grid grid-cols-1 lg:grid-cols-2 gap-6">
            @if($project->scope)
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6">
                    <h3 class="text-lg font-semibold text-gray-900 mb-4">Scope</h3>
                    <div class="text-gray-700 whitespace-pre-wrap">{{ $project->scope }}</div>
                </div>
            </div>
            @endif

            @if($project->project_information)
            <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg">
                <div class="p-6">
                    <h3 class="text-lg font-semibold text-gray-900 mb-4">Project Information</h3>
                    <div class="text-gray-700 whitespace-pre-wrap">{{ $project->project_information }}</div>
                </div>
            </div>
            @endif
        </div>
        @endif

        <!-- RFI Section -->
        @if($project->status === 'RFI REQUESTED' && ($project->rfi_request_date || $project->rfi_due_date || $project->first_rfi_attachment || $project->second_rfi_request_date || $project->second_rfi_due_date || $project->second_rfi_attachment || $project->third_rfi_request_date || $project->third_rfi_due_date || $project->third_rfi_attachment))
        <div class="mt-6 bg-white overflow-hidden shadow-sm sm:rounded-lg">
            <div class="p-6">
                <h3 class="text-lg font-semibold text-gray-900 mb-4">RFI Details</h3>
                
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <!-- First RFI -->
                    @if($project->rfi_request_date || $project->rfi_due_date || $project->first_rfi_attachment)
                    <div class="bg-gray-50 p-4 rounded-lg">
                        <h4 class="font-semibold text-gray-900 mb-3">First RFI</h4>
                        <div class="space-y-2">
                            @if($project->rfi_request_date)
                            <div>
                                <label class="block text-sm font-medium text-gray-500">Request Date</label>
                                <p class="text-sm text-gray-900">{{ $project->rfi_request_date->format('M d, Y') }}</p>
                            </div>
                            @endif
                            @if($project->rfi_due_date)
                            <div>
                                <label class="block text-sm font-medium text-gray-500">Due Date</label>
                                <p class="text-sm text-gray-900">{{ $project->rfi_due_date->format('M d, Y') }}</p>
                            </div>
                            @endif
                            @if($project->first_rfi_attachment)
                            <div>
                                <label class="block text-sm font-medium text-gray-500">Attachment</label>
                                <a href="{{ Storage::url($project->first_rfi_attachment) }}" 
                                   target="_blank"
                                   class="inline-flex items-center text-blue-600 hover:text-blue-800 text-sm">
                                    <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                                    </svg>
                                    1st RFI Attachment
                                </a>
                            </div>
                            @endif
                        </div>
                    </div>
                    @endif

                    <!-- Second RFI -->
                    @if($project->second_rfi_request_date || $project->second_rfi_due_date || $project->second_rfi_attachment)
                    <div class="bg-gray-50 p-4 rounded-lg">
                        <h4 class="font-semibold text-gray-900 mb-3">Second RFI</h4>
                        <div class="space-y-2">
                            @if($project->second_rfi_request_date)
                            <div>
                                <label class="block text-sm font-medium text-gray-500">Request Date</label>
                                <p class="text-sm text-gray-900">{{ $project->second_rfi_request_date->format('M d, Y') }}</p>
                            </div>
                            @endif
                            @if($project->second_rfi_due_date)
                            <div>
                                <label class="block text-sm font-medium text-gray-500">Due Date</label>
                                <p class="text-sm text-gray-900">{{ $project->second_rfi_due_date->format('M d, Y') }}</p>
                            </div>
                            @endif
                            @if($project->second_rfi_attachment)
                            <div>
                                <label class="block text-sm font-medium text-gray-500">Attachment</label>
                                <a href="{{ Storage::url($project->second_rfi_attachment) }}" 
                                   target="_blank"
                                   class="inline-flex items-center text-blue-600 hover:text-blue-800 text-sm">
                                    <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                                    </svg>
                                    2nd RFI Attachment
                                </a>
                            </div>
                            @endif
                        </div>
                    </div>
                    @endif

                    <!-- Third RFI -->
                    @if($project->third_rfi_request_date || $project->third_rfi_due_date || $project->third_rfi_attachment)
                    <div class="bg-gray-50 p-4 rounded-lg">
                        <h4 class="font-semibold text-gray-900 mb-3">Third RFI</h4>
                        <div class="space-y-2">
                            @if($project->third_rfi_request_date)
                            <div>
                                <label class="block text-sm font-medium text-gray-500">Request Date</label>
                                <p class="text-sm text-gray-900">{{ $project->third_rfi_request_date->format('M d, Y') }}</p>
                            </div>
                            @endif
                            @if($project->third_rfi_due_date)
                            <div>
                                <label class="block text-sm font-medium text-gray-500">Due Date</label>
                                <p class="text-sm text-gray-900">{{ $project->third_rfi_due_date->format('M d, Y') }}</p>
                            </div>
                            @endif
                            @if($project->third_rfi_attachment)
                            <div>
                                <label class="block text-sm font-medium text-gray-500">Attachment</label>
                                <a href="{{ Storage::url($project->third_rfi_attachment) }}" 
                                   target="_blank"
                                   class="inline-flex items-center text-blue-600 hover:text-blue-800 text-sm">
                                    <svg class="w-4 h-4 mr-1" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"></path>
                                    </svg>
                                    3rd RFI Attachment
                                </a>
                            </div>
                            @endif
                        </div>
                    </div>
                    @endif
                </div>
            </div>
        </div>
        @endif

        <!-- Remarks Section -->
        <div class="mt-6 bg-white overflow-hidden shadow-sm sm:rounded-lg">
            <div class="p-6">
                <div class="flex justify-between items-center mb-4">
                    <h3 class="text-lg font-semibold text-gray-900">Remarks ({{ $project->remarks->count() }})</h3>
                </div>

                <!-- Add Remark Form -->
                <form method="POST" action="{{ route('admin.projects.remarks.store', $project) }}" class="mb-6">
                    @csrf
                    <div class="flex space-x-4">
                        <div class="flex-1">
                            <textarea name="remark" 
                                      rows="3" 
                                      placeholder="Add a remark..."
                                      class="w-full px-3 py-2 border border-gray-300 rounded-md focus:outline-none focus:ring-2 focus:ring-blue-500 @error('remark') border-red-500 @enderror"></textarea>
                            @error('remark')
                                <p class="mt-1 text-sm text-red-600">{{ $message }}</p>
                            @enderror
                        </div>
                        <div class="flex-shrink-0">
                            <button type="submit" 
                                    class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded h-full">
                                Add Remark
                            </button>
                        </div>
                    </div>
                </form>

                <!-- Remarks List -->
                @forelse($project->remarks as $remark)
                    <div class="border-b border-gray-200 pb-4 mb-4 last:border-b-0 last:pb-0 last:mb-0">
                        <div class="flex items-start space-x-3">
                            <div class="flex-shrink-0">
                                <div class="h-8 w-8 rounded-full bg-blue-500 flex items-center justify-center text-white text-xs font-medium">
                                    {{ $remark->user->initials() }}
                                </div>
                            </div>
                            <div class="flex-1">
                                <div class="flex items-center space-x-2 mb-1">
                                    <span class="font-medium text-gray-900">{{ $remark->user->name }}</span>
                                    <span class="text-gray-500 text-sm">{{ $remark->created_at->format('M d, Y \a\t g:i A') }}</span>
                                </div>
                                <div class="text-gray-700 whitespace-pre-wrap">{{ $remark->remark }}</div>
                            </div>
                        </div>
                    </div>
                @empty
                    <p class="text-gray-500 text-center py-4">No remarks yet.</p>
                @endforelse
            </div>
        </div>

        <!-- Actions -->
        <div class="mt-6 bg-white overflow-hidden shadow-sm sm:rounded-lg">
            <div class="p-6">
                <h3 class="text-lg font-semibold text-gray-900 mb-4">Actions</h3>
                <div class="flex space-x-4">
                    <a href="{{ route('admin.projects.edit', $project) }}" 
                       class="bg-blue-500 hover:bg-blue-700 text-white font-bold py-2 px-4 rounded">
                        Edit Project
                    </a>
                    
                    @if(auth()->user()->role === 'admin')
                    <form method="POST" 
                          action="{{ route('admin.projects.destroy', $project) }}" 
                          class="inline"
                          onsubmit="const r = prompt('Delete this project? This cannot be undone.\n\nReason (sent to the estimator):'); if (r === null) return false; if (!r.trim()) { alert('Please enter a reason.'); return false; } this.reason.value = r.trim(); return true;">
                        @csrf
                        <input type="hidden" name="reason">
                        @method('DELETE')
                        <button type="submit" 
                                class="bg-red-500 hover:bg-red-700 text-white font-bold py-2 px-4 rounded">
                            Delete Project
                        </button>
                    </form>
                    @endif
                </div>
            </div>
        </div>
    </div>
</div>
@include('admin.projects.partials.reopen-modal')
@endsection