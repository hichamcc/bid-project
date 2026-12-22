<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $query = User::query();

        // Search functionality
        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('name', 'like', '%' . $request->search . '%')
                  ->orWhere('email', 'like', '%' . $request->search . '%');
            });
        }

        // Filter by role
        if ($request->filled('role')) {
            $query->where('role', $request->role);
        }

        // Active by default; deactivated users are one filter away.
        $status = $request->get('status', 'active');
        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        $users = $query->orderBy('created_at', 'desc')->paginate(10)->withQueryString();

        return view('admin.users.index', compact('users'));
    }

    public function create()
    {
        return view('admin.users.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:users',
            'role' => 'required|in:admin,estimator,head_estimator,bid_coordinator',
            'password' => 'required|string|min:8|confirmed',
            'weight' => 'nullable|numeric|min:0',
            'MU' => 'nullable|in:yes,no',
            'NON_MU' => 'nullable|in:yes,no',
            'location' => 'nullable|string|max:255',
        ]);

        User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role' => $validated['role'],
            'password' => Hash::make($validated['password']),
            'weight' => $validated['weight'] ?? null,
            'MU' => $validated['MU'] ?? null,
            'NON_MU' => $validated['NON_MU'] ?? null,
            'location' => $validated['location'] ?? null,
        ]);

        return redirect()->route('admin.users.index')
            ->with('success', 'User created successfully.');
    }

    public function show(User $user)
    {
        return view('admin.users.show', compact('user'));
    }

    public function edit(User $user)
    {
        return view('admin.users.edit', compact('user'));
    }

    public function update(Request $request, User $user)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users')->ignore($user->id)],
            'role' => 'required|in:admin,estimator,head_estimator,bid_coordinator',
            'password' => 'nullable|string|min:8|confirmed',
            'weight' => 'nullable|numeric|min:0',
            'MU' => 'nullable|in:yes,no',
            'NON_MU' => 'nullable|in:yes,no',
            'location' => 'nullable|string|max:255',
        ]);

        $user->update([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role' => $validated['role'],
            'weight' => $validated['weight'] ?? null,
            'MU' => $validated['MU'] ?? null,
            'NON_MU' => $validated['NON_MU'] ?? null,
            'location' => $validated['location'] ?? null,
        ]);

        // Only update password if provided
        if (!empty($validated['password'])) {
            $user->update(['password' => Hash::make($validated['password'])]);
        }

        return redirect()->route('admin.users.index')
            ->with('success', 'User updated successfully.');
    }

    /**
     * Deactivate instead of deleting: the user can't log in and gets no new work,
     * but their jobs, remarks and reports keep their name. Upcoming open jobs must
     * be given to someone else first.
     */
    public function deactivate(User $user)
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', 'You cannot deactivate your own account.');
        }

        if ($user->isAdmin() && User::where('role', 'admin')->active()->count() <= 1) {
            return back()->with('error', 'Cannot deactivate the last active admin user.');
        }

        $openJobs = $user->openJobs();
        if ($openJobs->isNotEmpty()) {
            return back()
                ->with('error', "{$user->name} still has open jobs. Swap another estimator in on each job below, then deactivate.")
                ->with('open_jobs', $openJobs->all());
        }

        $user->update(['is_active' => false, 'deactivated_at' => now()]);

        return back()->with('success', "{$user->name} has been deactivated.");
    }

    public function reactivate(User $user)
    {
        $user->update(['is_active' => true, 'deactivated_at' => null]);

        return back()->with('success', "{$user->name} has been reactivated.");
    }

    public function destroy(User $user)
    {
        // Prevent deleting the last admin
        if ($user->isAdmin() && User::where('role', 'admin')->count() <= 1) {
            return redirect()->route('admin.users.index')
                ->with('error', 'Cannot delete the last admin user.');
        }

        // Deleting would unassign their projects, delete their remarks and drop them
        // from past jobs. Only users with no history (e.g. created by mistake) are deleted.
        if ($user->hasHistory()) {
            return back()->with('error', "{$user->name} has jobs or remarks in the system and can't be deleted. Deactivate them instead.");
        }

        $user->delete();

        return redirect()->route('admin.users.index')
            ->with('success', 'User deleted successfully.');
    }
}