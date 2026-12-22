{{-- Deactivate / Reactivate / Delete for one user. $buttons = true renders the large buttons (details page). --}}
@php
    $buttons = $buttons ?? false;
    // Full class names (not built from parts) so Tailwind picks them up.
    $classes = $buttons
        ? [
            'yellow' => 'bg-yellow-500 hover:bg-yellow-600 text-white font-bold py-2 px-4 rounded',
            'green'  => 'bg-green-500 hover:bg-green-700 text-white font-bold py-2 px-4 rounded',
            'red'    => 'bg-red-500 hover:bg-red-700 text-white font-bold py-2 px-4 rounded',
        ]
        : [
            'yellow' => 'text-yellow-600 hover:text-yellow-800',
            'green'  => 'text-green-600 hover:text-green-900',
            'red'    => 'text-red-600 hover:text-red-900',
        ];
@endphp
@if($user->id !== auth()->id())
    @if($user->is_active)
        <form method="POST" action="{{ route('admin.users.deactivate', $user) }}" class="inline"
              onsubmit="return confirm('Deactivate {{ addslashes($user->name) }}? They will no longer be able to log in or receive new jobs. Their past work stays in the system.')">
            @csrf
            <button type="submit" class="{{ $classes['yellow'] }}">Deactivate</button>
        </form>
    @else
        <form method="POST" action="{{ route('admin.users.reactivate', $user) }}" class="inline">
            @csrf
            <button type="submit" class="{{ $classes['green'] }}">Reactivate</button>
        </form>
    @endif
    <form method="POST" action="{{ route('admin.users.destroy', $user) }}" class="inline"
          onsubmit="return confirm('Permanently delete this user? Only possible for users with no jobs or remarks. This cannot be undone.')">
        @csrf
        @method('DELETE')
        <button type="submit" class="{{ $classes['red'] }}">Delete</button>
    </form>
@endif
