{{-- Flash messages for the Users pages, plus the open jobs that block a deactivation. --}}
@if(session('success'))
    <div class="bg-green-100 border border-green-400 text-green-700 px-4 py-3 rounded mb-6">
        {{ session('success') }}
    </div>
@endif

@if(session('error'))
    <div class="bg-red-100 border border-red-400 text-red-700 px-4 py-3 rounded mb-6">
        {{ session('error') }}
        @if(session('open_jobs'))
            <ul class="mt-2 list-disc list-inside text-sm">
                @foreach(session('open_jobs') as $job)
                    <li>
                        <a href="{{ $job['url'] }}" class="underline hover:text-red-900">{{ $job['label'] }}</a>
                        @if($job['due'])
                            <span class="text-red-600">— due {{ $job['due'] }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
@endif
