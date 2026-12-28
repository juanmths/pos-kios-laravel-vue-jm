<?php

namespace App\Http\Controllers\Owner;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Owner\StoreUserRequest;
use App\Http\Requests\Owner\UpdateUserRequest;
use App\Models\AppSetting;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $actor = $request->user();
        $search = trim((string) $request->query('search', ''));
        $roleFilter = trim((string) $request->query('role', ''));
        $statusFilter = trim((string) $request->query('status', ''));

        $users = User::query()
            ->when($search !== '', function ($query) use ($search): void {
                $like = '%'.$search.'%';
                $query->where(function ($subQuery) use ($like): void {
                    $subQuery->where('name', 'like', $like)
                        ->orWhere('username', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('phone', 'like', $like);
                });
            })
            ->when($roleFilter !== '', function ($query) use ($roleFilter): void {
                $query->where('role', $roleFilter);
            })
            ->when($statusFilter === 'active', function ($query): void {
                $query->where('is_active', true);
            })
            ->when($statusFilter === 'inactive', function ($query): void {
                $query->where('is_active', false);
            })
            ->orderByRaw("CASE role WHEN 'owner' THEN 1 WHEN 'admin' THEN 2 ELSE 3 END")
            ->orderBy('name')
            ->get()
            ->map(function (User $user) use ($actor): array {
                $isSelf = $user->id === $actor->id;
                $isProtectedOwner = $user->isOwner() && ! $actor->isOwner();

                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'username' => $user->username,
                    'email' => $user->email,
                    'phone' => $user->phone,
                    'role' => $user->role?->value ?? (string) $user->role,
                    'role_label' => $user->role?->label() ?? (string) $user->role,
                    'is_owner' => $user->isOwner(),
                    'is_self' => $isSelf,
                    'is_active' => (bool) $user->is_active,
                    'can_add_product' => (bool) $user->can_add_product,
                    'effective_can_add_product' => $user->canAddProducts(),
                    'created_at' => $user->created_at?->format('d/m/Y'),
                    'can_edit' => ! $isProtectedOwner,
                    'can_delete' => ! $isSelf && ! $isProtectedOwner,
                    'can_toggle_active' => ! $isSelf && ! $isProtectedOwner,
                    'can_toggle_add_product' => $user->isKasir(),
                ];
            })
            ->values()
            ->all();

        $allCounts = User::query()
            ->selectRaw("
                COUNT(*) as total_users,
                SUM(CASE WHEN role IN ('owner', 'admin') THEN 1 ELSE 0 END) as admin_count,
                SUM(CASE WHEN role = 'kasir' THEN 1 ELSE 0 END) as kasir_count,
                SUM(CASE WHEN role = 'kasir' AND can_add_product = 1 THEN 1 ELSE 0 END) as kasir_can_add_count,
                SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active_count
            ")
            ->first();

        return Inertia::render('Owner/Users/Index', [
            'users' => $users,
            'summary' => [
                'total_users' => (int) ($allCounts?->total_users ?? 0),
                'admin_count' => (int) ($allCounts?->admin_count ?? 0),
                'kasir_count' => (int) ($allCounts?->kasir_count ?? 0),
                'kasir_can_add_count' => (int) ($allCounts?->kasir_can_add_count ?? 0),
                'active_count' => (int) ($allCounts?->active_count ?? 0),
            ],
            'kasirAddProductDefault' => AppSetting::getBool(AppSetting::KEY_KASIR_CAN_ADD_PRODUCT, false),
            'filters' => [
                'search' => $search,
                'role' => $roleFilter,
                'status' => $statusFilter,
            ],
            'roles' => [
                ['value' => UserRole::Admin->value, 'label' => UserRole::Admin->label()],
                ['value' => UserRole::Kasir->value, 'label' => UserRole::Kasir->label()],
            ],
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $role = UserRole::from($data['role']);

        $canAddProduct = $role === UserRole::Admin
            ? true
            : ($request->has('can_add_product')
                ? $request->boolean('can_add_product')
                : AppSetting::getBool(AppSetting::KEY_KASIR_CAN_ADD_PRODUCT, false));

        User::create([
            'name' => trim($data['name']),
            'username' => strtolower(trim($data['username'])),
            'email' => strtolower(trim($data['email'])),
            'phone' => filled($data['phone'] ?? null) ? trim($data['phone']) : null,
            'role' => $role,
            'password' => $data['password'],
            'is_active' => $data['is_active'] ?? true,
            'can_add_product' => $canAddProduct,
        ]);

        return back()->with('success', 'Pengguna baru berhasil ditambahkan.');
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $actor = $request->user();
        $data = $request->validated();
        $newRole = UserRole::from($data['role']);
        $isActive = $request->has('is_active') ? $request->boolean('is_active') : (bool) $user->is_active;

        if ($user->id === $actor->id) {
            if (! $isActive) {
                return back()->with('error', 'Anda tidak dapat menonaktifkan akun sendiri.');
            }

            if ($user->isAdminOrOwner() && $newRole === UserRole::Kasir) {
                return back()->with('error', 'Anda tidak dapat menurunkan peran akun sendiri menjadi Kasir.');
            }
        }

        $payload = [
            'name' => trim($data['name']),
            'username' => strtolower(trim($data['username'])),
            'email' => strtolower(trim($data['email'])),
            'phone' => filled($data['phone'] ?? null) ? trim($data['phone']) : null,
            'role' => $newRole,
            'is_active' => $isActive,
            'can_add_product' => $newRole === UserRole::Kasir
                ? ($request->has('can_add_product') ? $request->boolean('can_add_product') : (bool) $user->can_add_product)
                : true,
        ];

        if (filled($data['password'] ?? null)) {
            $payload['password'] = $data['password'];
        }

        $user->update($payload);

        return back()->with('success', "Data pengguna {$user->name} berhasil diperbarui.");
    }

    public function toggleActive(Request $request, User $user): RedirectResponse
    {
        $actor = $request->user();

        if ($user->isOwner() && ! $actor->isOwner()) {
            abort(403, 'Anda tidak memiliki izin mengubah akun Pemilik.');
        }

        if ($user->id === $actor->id) {
            return back()->with('error', 'Anda tidak dapat menonaktifkan akun sendiri.');
        }

        $user->update([
            'is_active' => ! $user->is_active,
        ]);

        $statusText = $user->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Akun {$user->name} berhasil {$statusText}.");
    }

    public function toggleAddProduct(User $user): RedirectResponse
    {
        if (! $user->isKasir()) {
            return back()->with('error', 'Admin dan Owner selalu memiliki izin tambah produk.');
        }

        $user->update([
            'can_add_product' => ! $user->can_add_product,
        ]);

        $statusText = $user->can_add_product ? 'diaktifkan' : 'dinonaktifkan';

        return back()->with('success', "Izin tambah produk untuk {$user->name} berhasil {$statusText}.");
    }

    public function updateKasirAddProductSetting(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
        ]);

        $enabled = (bool) $data['enabled'];

        DB::transaction(function () use ($enabled): void {
            AppSetting::setBool(AppSetting::KEY_KASIR_CAN_ADD_PRODUCT, $enabled);

            User::query()
                ->where('role', UserRole::Kasir->value)
                ->update(['can_add_product' => $enabled]);
        });

        $message = $enabled
            ? 'Tambah produk di kasir diaktifkan untuk seluruh akun kasir.'
            : 'Tambah produk di kasir dinonaktifkan untuk seluruh akun kasir.';

        return back()->with('success', $message);
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $actor = $request->user();

        if ($user->isOwner() && ! $actor->isOwner()) {
            abort(403, 'Anda tidak memiliki izin menghapus akun Pemilik.');
        }

        if ($user->id === $actor->id) {
            return back()->with('error', 'Anda tidak dapat menghapus akun sendiri.');
        }

        $hasHistory = $user->transactions()->exists()
            || $user->shifts()->exists()
            || $user->stockMovements()->exists()
            || $user->debtPayments()->exists();

        if ($hasHistory) {
            return back()->with(
                'error',
                'Pengguna memiliki riwayat operasional. Nonaktifkan akun saja agar riwayat tetap terjaga.'
            );
        }

        $name = $user->name;
        $user->delete();

        return back()->with('success', "Akun {$name} berhasil dihapus.");
    }
}
