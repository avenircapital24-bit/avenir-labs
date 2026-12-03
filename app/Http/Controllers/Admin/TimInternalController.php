<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Spatie\Permission\Models\Role;

class TimInternalController extends Controller
{
    public function index(Request $request)
    {
        $query = User::role('tim_internal')
            ->leftJoin('user_profiles', 'users.id', '=', 'user_profiles.user_id')
            ->select('users.*', 'user_profiles.position')
            ->orderBy('users.created_at', 'desc');

        if ($request->has('search') && $request->search != '') {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('users.name', 'like', '%' . $search . '%')
                  ->orWhere('users.email', 'like', '%' . $search . '%');
            });
        }

        $teamResearchUsers = $query->paginate(10)->withQueryString();
        $teamResearchUsers->getCollection()->transform(function (User $user) {
            $user->setRelation('roles', $user->getRoleNames());
            return $user;
        });

        return Inertia::render('Admin/TimInternal/Index', [
            'teamResearch' => $teamResearchUsers,
            'availableRoles' => Role::orderBy('name')->pluck('name'),
            'filters' => $request->only('search')
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|lowercase|email|max:255|unique:'.User::class,
            'position' => 'nullable|string|max:255',
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
        ]);

        $user->assignRole('tim_internal');

        DB::table('user_profiles')->updateOrInsert(
            ['user_id' => $user->id],
            ['position' => $request->position ?: 'Senior Equity Analyst', 'updated_at' => now()]
        );

        return redirect()->back()->with('success', 'Akun Tim Internal berhasil ditambahkan!');
    }

    public function update(Request $request, $id)
    {
        $user = User::findOrFail($id);

        $rules = [
            'name' => 'required|string|max:255',
            'email' => 'required|string|lowercase|email|max:255|unique:'.User::class.',email,'.$user->id,
            'position' => 'nullable|string|max:255',
            'role' => 'required|string|exists:roles,name',
        ];

        if ($request->filled('password')) {
            $rules['password'] = ['confirmed', Rules\Password::defaults()];
        }

        $validated = $request->validate($rules);

        DB::transaction(function () use ($user, $validated) {
            $user->name = $validated['name'];
            $user->email = $validated['email'];
            if (!empty($validated['password'])) {
                $user->password = Hash::make($validated['password']);
            }
            $user->save();

            DB::table('user_profiles')->updateOrInsert(
                ['user_id' => $user->id],
                ['position' => $validated['position'], 'updated_at' => now()]
            );

            $user->syncRoles([$validated['role']]);
        });

        return redirect()->back()->with('success', 'Akun Tim Internal berhasil diperbarui!');
    }

    public function destroy($id)
    {
        $user = User::findOrFail($id);
        
        // Prevent deleting oneself if they are somehow doing it
        if (auth()->id() === $user->id) {
            return redirect()->back()->with('error', 'Tidak dapat menghapus akun sendiri!');
        }

        $user->delete();

        return redirect()->back()->with('success', 'Akun Tim Internal berhasil dihapus!');
    }
}
