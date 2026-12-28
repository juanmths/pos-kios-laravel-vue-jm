<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    Pencil,
    Power,
    Search,
    Shield,
    Trash2,
    UserPlus,
    X,
} from 'lucide-vue-next';
import DashboardLayout from '../../../Layouts/DashboardLayout.vue';
import { BaseBadge, BaseButton, BaseInput, BaseModal, BaseTable } from '../../../Components/UI';

const props = defineProps({
    users: {
        type: Array,
        default: () => [],
    },
    summary: {
        type: Object,
        required: true,
    },
    kasirAddProductDefault: {
        type: Boolean,
        default: false,
    },
    filters: {
        type: Object,
        default: () => ({ search: '', role: '', status: '' }),
    },
    roles: {
        type: Array,
        default: () => [
            { value: 'admin', label: 'Admin' },
            { value: 'kasir', label: 'Kasir' },
        ],
    },
});

const search = ref(props.filters.search || '');
const roleFilter = ref(props.filters.role || '');
const statusFilter = ref(props.filters.status || '');

const formModalOpen = ref(false);
const deleteModalOpen = ref(false);
const editingUser = ref(null);
const deletingUser = ref(null);
const settingProcessing = ref(false);
const togglingUserId = ref(null);

let searchTimer = null;

const columns = [
    { key: 'name', label: 'Pengguna' },
    { key: 'role', label: 'Peran' },
    { key: 'can_add_product', label: 'Tambah Produk (Kasir)' },
    { key: 'status', label: 'Status' },
    { key: 'actions', label: 'Aksi', align: 'right' },
];

const form = useForm({
    name: '',
    username: '',
    email: '',
    phone: '',
    role: 'kasir',
    password: '',
    password_confirmation: '',
    is_active: true,
    can_add_product: false,
});

const deleteForm = useForm({});

const kasirTotal = computed(() => Number(props.summary?.kasir_count || 0));
const kasirCanAddCount = computed(() => Number(props.summary?.kasir_can_add_count || 0));

const allKasirEnabled = computed(() => {
    if (kasirTotal.value === 0) {
        return Boolean(props.kasirAddProductDefault);
    }

    return kasirCanAddCount.value === kasirTotal.value;
});

const kasirSettingStatus = computed(() => {
    if (kasirTotal.value === 0) {
        return props.kasirAddProductDefault
            ? { label: 'Aktif (Default)', variant: 'success' }
            : { label: 'Nonaktif', variant: 'neutral' };
    }

    if (kasirCanAddCount.value === kasirTotal.value) {
        return { label: 'Aktif Semua', variant: 'success' };
    }

    if (kasirCanAddCount.value > 0) {
        return {
            label: `Sebagian Aktif (${kasirCanAddCount.value}/${kasirTotal.value})`,
            variant: 'warning',
        };
    }

    return { label: 'Nonaktif', variant: 'neutral' };
});

function applyFilters() {
    router.get(
        '/users',
        {
            search: search.value || undefined,
            role: roleFilter.value || undefined,
            status: statusFilter.value || undefined,
        },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
}

function onSearchInput() {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(applyFilters, 300);
}

function resetFilters() {
    search.value = '';
    roleFilter.value = '';
    statusFilter.value = '';
    applyFilters();
}

function roleBadgeVariant(role) {
    if (role === 'owner') {
        return 'warning';
    }

    if (role === 'admin') {
        return 'info';
    }

    return 'neutral';
}

function openCreateModal() {
    editingUser.value = null;
    form.reset();
    form.clearErrors();
    form.role = 'kasir';
    form.is_active = true;
    form.can_add_product = Boolean(props.kasirAddProductDefault);
    formModalOpen.value = true;
}

function openEditModal(user) {
    editingUser.value = user;
    form.clearErrors();
    form.name = user.name;
    form.username = user.username || '';
    form.email = user.email;
    form.phone = user.phone || '';
    form.role = user.role;
    form.password = '';
    form.password_confirmation = '';
    form.is_active = Boolean(user.is_active);
    form.can_add_product = Boolean(user.can_add_product);
    formModalOpen.value = true;
}

function submitUser() {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            formModalOpen.value = false;
            editingUser.value = null;
            form.reset('password', 'password_confirmation');
        },
    };

    if (editingUser.value) {
        form.put(`/users/${editingUser.value.id}`, options);
    } else {
        form.post('/users', options);
    }
}

function toggleGlobalKasirAddProduct() {
    if (settingProcessing.value) {
        return;
    }

    settingProcessing.value = true;
    router.put(
        '/users/settings/kasir-add-product',
        { enabled: !allKasirEnabled.value },
        {
            preserveScroll: true,
            onFinish: () => {
                settingProcessing.value = false;
            },
        },
    );
}

function toggleUserAddProduct(user) {
    if (!user.can_toggle_add_product || togglingUserId.value === user.id) {
        return;
    }

    togglingUserId.value = user.id;
    router.patch(
        `/users/${user.id}/toggle-add-product`,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                togglingUserId.value = null;
            },
        },
    );
}

function toggleUserActive(user) {
    if (!user.can_toggle_active || togglingUserId.value === user.id) {
        return;
    }

    togglingUserId.value = user.id;
    router.patch(
        `/users/${user.id}/toggle-active`,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                togglingUserId.value = null;
            },
        },
    );
}

function openDeleteModal(user) {
    deletingUser.value = user;
    deleteModalOpen.value = true;
}

function confirmDelete() {
    if (!deletingUser.value) {
        return;
    }

    deleteForm.delete(`/users/${deletingUser.value.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            deleteModalOpen.value = false;
            deletingUser.value = null;
        },
    });
}
</script>

<template>
    <Head title="Pengguna & Akses" />

    <DashboardLayout
        title="Pengguna & Akses"
        subtitle="Kelola akun admin, kasir, serta izin tambah produk di kasir"
    >
        <template #actions>
            <BaseButton variant="primary" size="sm" @click="openCreateModal">
                <UserPlus class="h-4 w-4" :stroke-width="1.5" aria-hidden="true" />
                <span>Tambah Pengguna</span>
            </BaseButton>
        </template>

        <!-- Setelan Global Izin Tambah Produk di Kasir -->
        <section
            aria-label="Setelan tambah produk di kasir"
            class="pos-surface flex flex-col gap-4 px-4 py-4 sm:flex-row sm:items-center sm:justify-between"
        >
            <div class="flex min-w-0 items-start gap-3">
                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-blue-200 bg-blue-50 text-[#2563EB]">
                    <Shield class="h-4 w-4" :stroke-width="1.5" aria-hidden="true" />
                </span>
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <h2 class="text-[14px] font-semibold text-[#0F172A]">Tambah Produk di Kasir</h2>
                        <BaseBadge :variant="kasirSettingStatus.variant" dot>
                            {{ kasirSettingStatus.label }}
                        </BaseBadge>
                    </div>
                    <p class="mt-0.5 text-[12px] text-[#64748B]">
                        Jika diaktifkan, akun kasir dapat memindai barcode baru dan menambahkan produk langsung dari layar kasir web maupun aplikasi mobile. Pengaturan ini juga menjadi bawaan untuk akun kasir baru.
                    </p>
                </div>
            </div>

            <div class="flex shrink-0 items-center gap-2.5 self-start sm:self-center">
                <span class="text-[12px] font-medium text-[#0F172A]">
                    {{ allKasirEnabled ? 'Aktif' : 'Nonaktif' }}
                </span>
                <button
                    type="button"
                    role="switch"
                    :aria-checked="allKasirEnabled ? 'true' : 'false'"
                    aria-label="Aktifkan tambah produk untuk semua kasir"
                    :disabled="settingProcessing"
                    :class="[
                        'relative inline-flex h-6 w-11 shrink-0 cursor-pointer items-center rounded-full border transition-colors duration-150 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#2563EB] disabled:opacity-50',
                        allKasirEnabled
                            ? 'border-[#2563EB] bg-[#2563EB]'
                            : 'border-slate-300 bg-slate-200',
                    ]"
                    @click="toggleGlobalKasirAddProduct"
                >
                    <span
                        :class="[
                            'inline-block h-4 w-4 rounded-full bg-white transition-transform duration-150',
                            allKasirEnabled ? 'translate-x-6' : 'translate-x-1',
                        ]"
                    />
                </button>
            </div>
        </section>

        <!-- Ringkasan Pengguna -->
        <section
            aria-label="Ringkasan pengguna"
            class="grid grid-cols-2 gap-3 lg:grid-cols-4"
        >
            <div class="pos-surface px-4 py-3">
                <p class="text-[12px] font-medium text-[#64748B]">Total Pengguna</p>
                <p class="pos-num mt-0.5 text-[20px] font-semibold leading-tight text-[#0F172A]">
                    {{ summary.total_users }}
                </p>
            </div>
            <div class="pos-surface px-4 py-3">
                <p class="text-[12px] font-medium text-[#64748B]">Admin &amp; Owner</p>
                <p class="pos-num mt-0.5 text-[20px] font-semibold leading-tight text-[#0F172A]">
                    {{ summary.admin_count }}
                </p>
            </div>
            <div class="pos-surface px-4 py-3">
                <p class="text-[12px] font-medium text-[#64748B]">Akun Kasir</p>
                <p class="pos-num mt-0.5 text-[20px] font-semibold leading-tight text-[#0F172A]">
                    {{ summary.kasir_count }}
                </p>
            </div>
            <div class="pos-surface px-4 py-3">
                <p class="text-[12px] font-medium text-[#64748B]">Kasir Boleh Tambah Barang</p>
                <p class="pos-num mt-0.5 text-[20px] font-semibold leading-tight text-blue-700">
                    {{ summary.kasir_can_add_count }}
                </p>
            </div>
        </section>

        <!-- Tabel Daftar Pengguna -->
        <BaseTable
            dense
            :columns="columns"
            :rows="users"
            empty-title="Tidak ada pengguna ditemukan"
            empty-description="Tambahkan akun admin atau kasir baru, atau ubah filter pencarian."
        >
            <template #toolbar>
                <div class="flex flex-col gap-2.5 lg:flex-row lg:items-center lg:justify-between">
                    <div class="flex flex-1 flex-col gap-2 sm:flex-row sm:items-center">
                        <div class="w-full sm:w-64">
                            <BaseInput
                                v-model="search"
                                type="search"
                                placeholder="Cari nama, username, email..."
                                aria-label="Cari pengguna"
                                @update:model-value="onSearchInput"
                            >
                                <template #leading>
                                    <Search class="h-4 w-4" :stroke-width="1.5" aria-hidden="true" />
                                </template>
                                <template v-if="search" #trailing>
                                    <button
                                        type="button"
                                        class="inline-flex h-6 w-6 items-center justify-center rounded-md text-[#64748B] hover:bg-slate-100 hover:text-[#0F172A]"
                                        aria-label="Hapus pencarian"
                                        @click="search = ''; applyFilters()"
                                    >
                                        <X class="h-3.5 w-3.5" :stroke-width="1.5" aria-hidden="true" />
                                    </button>
                                </template>
                            </BaseInput>
                        </div>

                        <select
                            v-model="roleFilter"
                            aria-label="Filter peran"
                            class="h-9 rounded-lg border border-[#E2E8F0] bg-white px-3 text-[13px] text-[#0F172A] focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                            @change="applyFilters"
                        >
                            <option value="">Semua peran</option>
                            <option value="owner">Pemilik (Owner)</option>
                            <option value="admin">Admin</option>
                            <option value="kasir">Kasir</option>
                        </select>

                        <select
                            v-model="statusFilter"
                            aria-label="Filter status akun"
                            class="h-9 rounded-lg border border-[#E2E8F0] bg-white px-3 text-[13px] text-[#0F172A] focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20"
                            @change="applyFilters"
                        >
                            <option value="">Semua status</option>
                            <option value="active">Aktif</option>
                            <option value="inactive">Nonaktif</option>
                        </select>

                        <BaseButton
                            v-if="search || roleFilter || statusFilter"
                            variant="ghost"
                            size="sm"
                            @click="resetFilters"
                        >
                            Reset
                        </BaseButton>
                    </div>

                    <p class="pos-num shrink-0 text-[12px] text-[#64748B]">
                        {{ users.length }} pengguna
                    </p>
                </div>
            </template>

            <template #cell-name="{ row }">
                <div>
                    <div class="flex flex-wrap items-center gap-1.5">
                        <p class="font-medium text-[#0F172A]">{{ row.name }}</p>
                        <BaseBadge v-if="row.is_self" variant="info" size="sm">Anda</BaseBadge>
                    </div>
                    <p class="text-[11px] text-[#64748B]">
                        @{{ row.username }} · {{ row.email }}<span v-if="row.phone"> · {{ row.phone }}</span>
                    </p>
                </div>
            </template>

            <template #cell-role="{ row }">
                <BaseBadge :variant="roleBadgeVariant(row.role)">
                    {{ row.role_label }}
                </BaseBadge>
            </template>

            <template #cell-can_add_product="{ row }">
                <div v-if="row.can_toggle_add_product" class="flex items-center gap-2">
                    <button
                        type="button"
                        role="switch"
                        :aria-checked="row.can_add_product ? 'true' : 'false'"
                        :aria-label="`Izin tambah produk untuk ${row.name}`"
                        :disabled="togglingUserId === row.id"
                        :class="[
                            'relative inline-flex h-5 w-9 shrink-0 cursor-pointer items-center rounded-full border transition-colors duration-150 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#2563EB] disabled:opacity-50',
                            row.can_add_product
                                ? 'border-[#2563EB] bg-[#2563EB]'
                                : 'border-slate-300 bg-slate-200',
                        ]"
                        @click="toggleUserAddProduct(row)"
                    >
                        <span
                            :class="[
                                'inline-block h-3.5 w-3.5 rounded-full bg-white transition-transform duration-150',
                                row.can_add_product ? 'translate-x-4.5' : 'translate-x-0.5',
                            ]"
                        />
                    </button>
                    <span class="text-[12px]" :class="row.can_add_product ? 'font-medium text-[#0F172A]' : 'text-[#64748B]'">
                        {{ row.can_add_product ? 'Diizinkan' : 'Dibatasi' }}
                    </span>
                </div>
                <BaseBadge v-else variant="success" size="sm">Selalu Aktif</BaseBadge>
            </template>

            <template #cell-status="{ row }">
                <BaseBadge :variant="row.is_active ? 'success' : 'danger'" dot>
                    {{ row.is_active ? 'Aktif' : 'Nonaktif' }}
                </BaseBadge>
            </template>

            <template #cell-actions="{ row }">
                <div class="flex justify-end gap-1">
                    <button
                        v-if="row.can_edit"
                        type="button"
                        class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-[#E2E8F0] bg-white text-[#0F172A] hover:bg-slate-50"
                        :aria-label="`Edit ${row.name}`"
                        title="Edit"
                        @click="openEditModal(row)"
                    >
                        <Pencil class="h-3.5 w-3.5" :stroke-width="1.5" aria-hidden="true" />
                    </button>
                    <button
                        v-if="row.can_toggle_active"
                        type="button"
                        :class="[
                            'inline-flex h-8 w-8 items-center justify-center rounded-lg border border-[#E2E8F0] bg-white hover:bg-slate-50',
                            row.is_active ? 'text-amber-600' : 'text-[#059669]',
                        ]"
                        :aria-label="row.is_active ? `Nonaktifkan ${row.name}` : `Aktifkan ${row.name}`"
                        :title="row.is_active ? 'Nonaktifkan akun' : 'Aktifkan akun'"
                        :disabled="togglingUserId === row.id"
                        @click="toggleUserActive(row)"
                    >
                        <Power class="h-3.5 w-3.5" :stroke-width="1.5" aria-hidden="true" />
                    </button>
                    <button
                        v-if="row.can_delete"
                        type="button"
                        class="inline-flex h-8 w-8 items-center justify-center rounded-lg border border-[#E2E8F0] bg-white text-[#DC2626] hover:bg-red-50"
                        :aria-label="`Hapus ${row.name}`"
                        title="Hapus"
                        @click="openDeleteModal(row)"
                    >
                        <Trash2 class="h-3.5 w-3.5" :stroke-width="1.5" aria-hidden="true" />
                    </button>
                </div>
            </template>
        </BaseTable>

        <!-- Modal Tambah / Edit Pengguna -->
        <BaseModal
            v-model:open="formModalOpen"
            :title="editingUser ? `Edit Pengguna: ${editingUser.name}` : 'Tambah Pengguna Baru'"
            description="Atur identitas akun, peran akses (Admin atau Kasir), dan izin tambah produk."
            size="md"
        >
            <form id="user-form" class="space-y-4" @submit.prevent="submitUser">
                <BaseInput
                    v-model="form.name"
                    label="Nama Lengkap"
                    placeholder="Contoh: Siti Rahma"
                    :error="form.errors.name"
                    required
                />

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <BaseInput
                        v-model="form.username"
                        label="Username"
                        placeholder="siti.kasir"
                        autocomplete="off"
                        :error="form.errors.username"
                        required
                    />
                    <BaseInput
                        v-model="form.phone"
                        label="Nomor HP"
                        placeholder="0812xxxxxxxx"
                        :error="form.errors.phone"
                    />
                </div>

                <BaseInput
                    v-model="form.email"
                    label="Email"
                    type="email"
                    placeholder="siti@poskios.test"
                    autocomplete="off"
                    :error="form.errors.email"
                    required
                />

                <div class="space-y-1.5">
                    <label for="user-role" class="block text-[13px] font-medium text-[#0F172A]">
                        Hak Akses <span class="ml-0.5 text-[#DC2626]" aria-hidden="true">*</span>
                    </label>
                    <select
                        id="user-role"
                        v-model="form.role"
                        :disabled="Boolean(editingUser?.is_owner)"
                        class="h-9 w-full rounded-lg border border-[#E2E8F0] bg-white px-3 text-[13px] text-[#0F172A] focus:border-[#2563EB] focus:outline-none focus:ring-2 focus:ring-[#2563EB]/20 disabled:bg-slate-50"
                    >
                        <option v-if="editingUser?.is_owner" value="owner">Pemilik (Owner)</option>
                        <option
                            v-for="roleOption in roles"
                            :key="roleOption.value"
                            :value="roleOption.value"
                        >
                            {{ roleOption.label }}
                        </option>
                    </select>
                    <p class="text-[12px] text-[#64748B]">
                        <template v-if="form.role === 'owner'">
                            Pemilik memiliki akses penuh ke seluruh fitur dan pengaturan kios.
                        </template>
                        <template v-else-if="form.role === 'admin'">
                            Admin dapat membuka dashboard, mengelola produk, stok, kasbon, laporan, pengguna, dan kasir.
                        </template>
                        <template v-else>
                            Kasir hanya mengakses layar kasir (POS). Izin tambah produk dapat diaktifkan sesuai kebutuhan.
                        </template>
                    </p>
                    <p v-if="form.errors.role" class="text-[12px] text-[#DC2626]">
                        {{ form.errors.role }}
                    </p>
                </div>

                <label
                    v-if="form.role === 'kasir'"
                    class="flex items-start gap-2.5 rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] px-3 py-2.5 text-[13px] text-[#0F172A]"
                >
                    <input
                        v-model="form.can_add_product"
                        type="checkbox"
                        class="mt-0.5 h-4 w-4 rounded border-[#E2E8F0] accent-[#2563EB]"
                    >
                    <span>
                        <span class="block font-medium">Izinkan tambah produk di kasir</span>
                        <span class="block text-[12px] text-[#64748B]">
                            Kasir dapat scan barcode barang baru dan menyimpannya dari kasir web atau aplikasi mobile.
                        </span>
                    </span>
                </label>

                <div class="grid grid-cols-1 gap-3 border-t border-[#E2E8F0] pt-4 sm:grid-cols-2">
                    <BaseInput
                        v-model="form.password"
                        :label="editingUser ? 'Kata Sandi Baru (Opsional)' : 'Kata Sandi'"
                        type="password"
                        autocomplete="new-password"
                        :placeholder="editingUser ? 'Kosongkan jika tidak diubah' : 'Minimal 6 karakter'"
                        :error="form.errors.password"
                        :required="!editingUser"
                    />
                    <BaseInput
                        v-model="form.password_confirmation"
                        label="Konfirmasi Kata Sandi"
                        type="password"
                        autocomplete="new-password"
                        placeholder="Ulangi kata sandi"
                        :required="!editingUser || Boolean(form.password)"
                    />
                </div>

                <label
                    v-if="!editingUser?.is_self"
                    class="flex items-center gap-2 text-[13px] text-[#0F172A]"
                >
                    <input
                        v-model="form.is_active"
                        type="checkbox"
                        class="h-4 w-4 rounded border-[#E2E8F0] accent-[#2563EB]"
                    >
                    <span>Akun aktif (dapat masuk ke aplikasi)</span>
                </label>
            </form>

            <template #footer>
                <BaseButton variant="outline" @click="formModalOpen = false">
                    Batal
                </BaseButton>
                <BaseButton
                    type="submit"
                    form="user-form"
                    variant="primary"
                    :loading="form.processing"
                >
                    {{ editingUser ? 'Simpan Perubahan' : 'Simpan Pengguna' }}
                </BaseButton>
            </template>
        </BaseModal>

        <!-- Modal Konfirmasi Hapus Pengguna -->
        <BaseModal
            v-model:open="deleteModalOpen"
            title="Hapus Pengguna"
            size="sm"
        >
            <p class="text-[13px] text-[#0F172A]">
                Akun <span class="font-semibold">{{ deletingUser?.name }}</span> (@{{ deletingUser?.username }}) akan dihapus permanen. Pengguna yang memiliki riwayat transaksi atau shift tidak dapat dihapus.
            </p>

            <template #footer>
                <BaseButton variant="outline" @click="deleteModalOpen = false">
                    Batal
                </BaseButton>
                <BaseButton variant="danger" :loading="deleteForm.processing" @click="confirmDelete">
                    Hapus Pengguna
                </BaseButton>
            </template>
        </BaseModal>
    </DashboardLayout>
</template>
