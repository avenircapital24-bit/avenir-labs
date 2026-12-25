<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Support\Facades\DB;

class UserController extends Controller
{
    private function applyTabFilter($query, ?string $tab)
    {
        $now = now();

        switch ($tab) {
            case 'subscriber_active':
                // Pelanggan berbayar yang aksesnya masih berlaku. Akses tanpa tanggal
                // akhir tetap diperlakukan sebagai akses aktif (legacy/lifetime).
                $query->where('user_profiles.is_subscriber', 1)
                    ->where(function ($q) {
                        $q->whereNull('user_profiles.subscription_package_id')
                          ->orWhere('user_profiles.subscription_package_id', '!=', 'trial');
                    })
                    ->where(function ($q) use ($now) {
                        $q->whereNull('user_profiles.subscription_ends_at')
                          ->orWhere('user_profiles.subscription_ends_at', '>=', $now);
                    });
                break;

            case 'free':
                // Akun gratis belum pernah memulai trial atau memiliki riwayat akses premium.
                $query->where(function ($q) {
                    $q->whereNull('user_profiles.is_subscriber')
                      ->orWhere('user_profiles.is_subscriber', 0);
                })->whereNull('user_profiles.subscription_ends_at')
                  ->whereNull('trial_email_history.first_trial_at');
                break;

            case 'trial_active':
                $query->where('user_profiles.subscription_package_id', 'trial')
                    ->where('user_profiles.subscription_ends_at', '>=', $now);
                break;

            case 'non_active':
                // Riwayat trial/premium yang sudah berakhir, termasuk data lama yang
                // belum memiliki subscription_package_id.
                $query->where(function ($q) use ($now) {
                    $q->where('user_profiles.subscription_ends_at', '<', $now)
                      ->orWhere(function ($q) {
                          $q->where(function ($q) {
                              $q->whereNull('user_profiles.is_subscriber')
                                ->orWhere('user_profiles.is_subscriber', 0);
                          })->whereNotNull('trial_email_history.first_trial_at');
                      });
                });
                break;
        }

        return $query;
    }

    /** Dipakai juga pencarian akun di dashboard baru, jadi daftar dan ekspornya memakai saringan yang sama */
    public function buildFilteredQuery(Request $request)
    {
        $query = DB::table('users')
            ->leftJoin('user_profiles', 'users.id', '=', 'user_profiles.user_id')
            ->leftJoin('trial_email_history', 'users.email', '=', 'trial_email_history.email_lower')
            ->leftJoin('subscription_packages', 'user_profiles.subscription_package_id', '=', 'subscription_packages.id')
            ->select(
                'users.id', 
                'users.name', 
                'users.email', 
                'users.email_verified_at',
                'users.created_at',
                'user_profiles.is_subscriber',
                'user_profiles.phone_number',
                'user_profiles.subscription_package_id',
                'user_profiles.subscription_ends_at',
                'trial_email_history.first_trial_at as trial_started_at',
                'subscription_packages.name as subscription_package_name',
                'subscription_packages.period_text as subscription_period_text',
                'subscription_packages.duration_days as subscription_duration_days'
            );

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('users.name', 'like', '%' . $search . '%')
                  ->orWhere('users.email', 'like', '%' . $search . '%')
                  ->orWhere('user_profiles.phone_number', 'like', '%' . $search . '%');
            });
        }

        $this->applyTabFilter($query, $request->input('tab', 'subscriber_active'));

        if ($request->filled('package_tier') && $request->package_tier !== 'all') {
            $tier = $request->package_tier;

            if (in_array($tier, ['pro', 'premium', 'bundle'], true)) {
                $packagePrefix = $tier === 'premium' ? 'plat_' : $tier . '_';
                $query->where('user_profiles.subscription_package_id', 'like', $packagePrefix . '%');
            }
        }

        if ($request->filled('package')) {
            $query->where('user_profiles.subscription_package_id', $request->package);
        }

        if ($request->filled('expires_in')) {
            $query->whereBetween('user_profiles.subscription_ends_at', [now(), now()->addDays((int) $request->expires_in)->endOfDay()]);
        }

        if ($request->filled('period') && $request->period !== 'all') {
            if ($request->period === 'monthly') {
                $query->where('subscription_packages.duration_days', '<=', 31);
            } elseif ($request->period === 'yearly') {
                $query->where('subscription_packages.duration_days', '>=', 300);
            }
        }

        if ($request->filled('role') && $request->role !== 'all') {
            $role = $request->role;
            $query->whereExists(function ($q) use ($role) {
                $q->select(DB::raw(1))
                  ->from('model_has_roles')
                  ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                  ->whereColumn('model_has_roles.model_id', 'users.id')
                  ->where('model_has_roles.model_type', \App\Models\User::class)
                  ->where('roles.name', $role);
            });
        }

        if ($request->filled('status') && $request->status !== 'all') {
            $status = $request->status;
            if ($status === 'subscriber') {
                $query->where('user_profiles.is_subscriber', 1);
            } elseif ($status === 'non_subscriber') {
                $query->where(function ($q) {
                    $q->whereNull('user_profiles.is_subscriber')
                      ->orWhere('user_profiles.is_subscriber', 0);
                });
            }
        }

        if ($request->filled('activation') && $request->activation !== 'all') {
            $activation = $request->activation;
            if ($activation === 'verified') {
                $query->whereNotNull('users.email_verified_at');
            } elseif ($activation === 'unverified') {
                $query->whereNull('users.email_verified_at');
            }
        }

        $sort = $request->input('sort', 'newest');
        if ($sort === 'package') {
            $query->orderBy('subscription_packages.name')->orderBy('users.name');
        } elseif ($sort === 'period') {
            $query->orderBy('subscription_packages.duration_days')->orderBy('users.name');
        } elseif ($sort === 'expiry') {
            $query->orderBy('user_profiles.subscription_ends_at')->orderBy('users.name');
        } else {
            $query->orderBy('users.created_at', 'desc');
        }

        return $query;
    }

    public function index(Request $request)
    {
        $query = $this->buildFilteredQuery($request);

        $paginated = $query->paginate(10)->withQueryString();

        $paginated->getCollection()->transform(function ($user) {
            $userModel = \App\Models\User::find($user->id);
            $user->roles = $userModel ? $userModel->getRoleNames() : collect([]);
            return $user;
        });

        return Inertia::render('Admin/Users/Index', [
            'users' => $paginated,
            'filters' => $request->only('search', 'role', 'status', 'activation', 'tab', 'package_tier', 'period', 'sort'),
            'availableRoles' => \Spatie\Permission\Models\Role::pluck('name'),
            'tabCounts' => $this->tabCounts(),
        ]);
    }

    private function tabCounts(): array
    {
        $baseQuery = fn () => DB::table('users')
            ->leftJoin('user_profiles', 'users.id', '=', 'user_profiles.user_id')
            ->leftJoin('trial_email_history', 'users.email', '=', 'trial_email_history.email_lower');

        return collect(['subscriber_active', 'free', 'trial_active', 'non_active'])
            ->mapWithKeys(function ($tab) use ($baseQuery) {
                $query = $baseQuery();
                $this->applyTabFilter($query, $tab);

                return [$tab => $query->count('users.id')];
            })
            ->all();
    }

    public function export(Request $request)
    {
        $users = $this->buildFilteredQuery($request)->get();

        $users->transform(function ($user) {
            $userModel = \App\Models\User::find($user->id);
            $user->roles = $userModel ? $userModel->getRoleNames() : collect([]);
            return $user;
        });

        $fileName = 'Data_User_Subscriber_' . date('Y-m-d_His') . '.xlsx';
        return \Maatwebsite\Excel\Facades\Excel::download(new \App\Exports\UsersExport($users), $fileName);
    }

    public function updateRole(Request $request, $id)
    {
        $request->validate([
            'role' => 'required|string|exists:roles,name',
        ]);

        $user = \App\Models\User::findOrFail($id);
        
        $user->syncRoles([$request->role]);

        return redirect()->back()->with('success', 'User role updated successfully.');
    }

    public function updatePosition(Request $request, $id)
    {
        $request->validate([
            'position' => 'nullable|string|max:255',
        ]);

        DB::table('user_profiles')->updateOrInsert(
            ['user_id' => $id],
            ['position' => $request->position, 'updated_at' => now()]
        );

        return redirect()->back()->with('success', 'Jabatan / Posisi user berhasil diperbarui.');
    }

    public function toggleActivation(Request $request, $id)
    {
        $user = \App\Models\User::findOrFail($id);

        if ($user->email_verified_at) {
            $user->email_verified_at = null;
            $user->save();
            return redirect()->back()->with('success', "Status aktivasi user \"{$user->name}\" diubah menjadi Belum Aktif.");
        } else {
            $user->email_verified_at = now();
            $user->save();
            return redirect()->back()->with('success', "Akun user \"{$user->name}\" berhasil diaktifkan.");
        }
    }

    public function destroy(\App\Models\User $user)
    {
        if ($user->hasRole('admin')) {
            return redirect()->back()->with('error', 'User Admin tidak dapat dihapus.');
        }
        $user->delete();
        return redirect()->back()->with('success', 'User berhasil dihapus.');
    }

    public function bulkDestroy(Request $request)
    {
        $request->validate([
            'ids' => 'required|array',
            'ids.*' => 'exists:users,id'
        ]);

        $adminIds = \App\Models\User::role('admin')->pluck('id')->toArray();
        $idsToDelete = array_diff($request->ids, $adminIds);

        if (empty($idsToDelete)) {
            return redirect()->back()->with('error', 'Tidak ada user yang bisa dihapus (User Admin dilindungi).');
        }

        \App\Models\User::whereIn('id', $idsToDelete)->delete();

        $message = 'Users terpilih berhasil dihapus.';
        if (count($request->ids) > count($idsToDelete)) {
            $message .= ' (Beberapa user Admin diabaikan dari penghapusan)';
        }

        return redirect()->back()->with('success', $message);
    }
}
