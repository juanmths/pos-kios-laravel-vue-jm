<script setup>
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    AlertCircle,
    ArrowLeftRight,
    BarChart3,
    BookOpen,
    CheckCircle2,
    LayoutDashboard,
    LogIn,
    LogOut,
    Menu,
    Package,
    ShoppingCart,
    Store,
    User,
    Users,
    X,
} from 'lucide-vue-next';
import BaseBadge from '../Components/UI/BaseBadge.vue';

const props = defineProps({
    title: {
        type: String,
        required: true,
    },
    subtitle: {
        type: String,
        default: '',
    },
    navGroups: {
        type: Array,
        default: null,
    },
});

const page = usePage();
const mobileMenuOpen = ref(false);
const menuTriggerRef = ref(null);
const mobileDrawerRef = ref(null);
const dismissedFlash = ref({ success: null, error: null });

const defaultNavGroups = [
    {
        label: 'Utama',
        items: [
            {
                label: 'Overview',
                href: '/dashboard',
                icon: LayoutDashboard,
            },
        ],
    },
    {
        label: 'Manajemen',
        items: [
            { label: 'Produk & Satuan', href: '/products', icon: Package },
            { label: 'Manajemen Stok', href: '/stocks', icon: ArrowLeftRight },
            { label: 'Buku Kasbon', href: '/debts', icon: BookOpen },
            { label: 'Laporan', href: '/reports', icon: BarChart3 },
            { label: 'Pengguna & Akses', href: '/users', icon: Users },
        ],
    },
    {
        label: 'Operasional',
        items: [
            { label: 'Kasir (POS)', href: '/pos', icon: ShoppingCart },
        ],
    },
];

const resolvedNavGroups = computed(() => props.navGroups ?? defaultNavGroups);
const currentUrl = computed(() => page.url.split('?')[0]);
const authUser = computed(() => page.props.auth?.user ?? null);
const dashboardRoleSubtitle = computed(() =>
    authUser.value?.role === 'admin' ? 'Dashboard Admin' : 'Dashboard Owner',
);
const appInfo = computed(() => page.props.app ?? {});
const timezoneLabel = computed(() => appInfo.value.timezone || 'Asia/Jayapura');

const activeSuccess = computed(() => {
    const message = page.props.flash?.success;
    return message && message !== dismissedFlash.value.success ? message : '';
});

const activeError = computed(() => {
    const message = page.props.flash?.error;
    return message && message !== dismissedFlash.value.error ? message : '';
});

function isActive(href) {
    if (!href) {
        return false;
    }

    if (href === '/') {
        return currentUrl.value === '/';
    }

    return currentUrl.value === href || currentUrl.value.startsWith(`${href}/`);
}

function closeMobileMenu() {
    mobileMenuOpen.value = false;
}

function logout() {
    closeMobileMenu();
    router.post('/logout');
}

function handleKeydown(event) {
    if (event.key === 'Escape' && mobileMenuOpen.value) {
        closeMobileMenu();
    }
}

watch(mobileMenuOpen, async (isOpen) => {
    if (typeof window === 'undefined') {
        return;
    }

    if (isOpen) {
        document.body.style.overflow = 'hidden';
        document.addEventListener('keydown', handleKeydown);
        await nextTick();
        mobileDrawerRef.value?.focus();
    } else {
        document.body.style.overflow = '';
        document.removeEventListener('keydown', handleKeydown);
        menuTriggerRef.value?.focus?.();
    }
});

onBeforeUnmount(() => {
    if (typeof window !== 'undefined') {
        document.body.style.overflow = '';
        document.removeEventListener('keydown', handleKeydown);
    }
});
</script>

<template>
    <div class="min-h-screen bg-[#F8FAFC] text-[#0F172A]">
        <a
            href="#main-content"
            class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-50 focus:rounded-lg focus:border focus:border-[#E2E8F0] focus:bg-white focus:px-3 focus:py-2 focus:text-[13px] focus:font-medium focus:text-[#0F172A]"
        >
            Lewati ke konten utama
        </a>

        <!-- Desktop Sidebar (240px tetap) -->
        <aside
            class="hidden lg:fixed lg:inset-y-0 lg:left-0 lg:z-30 lg:flex lg:w-[240px] lg:flex-col lg:border-r lg:border-[#E2E8F0] lg:bg-white"
            aria-label="Navigasi utama"
        >
            <Link
                href="/dashboard"
                class="flex h-14 shrink-0 items-center gap-2.5 border-b border-[#E2E8F0] px-4"
            >
                <span class="flex h-7 w-7 items-center justify-center rounded-lg border border-blue-200 bg-blue-50 text-[#2563EB]">
                    <Store class="h-4 w-4" :stroke-width="1.5" aria-hidden="true" />
                </span>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-[14px] font-semibold leading-tight text-[#0F172A]">
                        {{ appInfo.name || 'POS Kios' }}
                    </p>
                    <p class="text-[11px] leading-tight text-[#64748B]">{{ dashboardRoleSubtitle }}</p>
                </div>
            </Link>

            <nav class="flex-1 space-y-5 overflow-y-auto px-3 py-4">
                <div v-for="group in resolvedNavGroups" :key="group.label" class="space-y-1">
                    <p class="px-2.5 pb-1 text-[11px] font-semibold uppercase tracking-wide text-[#64748B]">
                        {{ group.label }}
                    </p>

                    <template v-for="item in group.items" :key="item.label">
                        <Link
                            v-if="item.href"
                            :href="item.href"
                            :aria-current="isActive(item.href) ? 'page' : undefined"
                            :class="[
                                'flex h-9 items-center gap-2.5 rounded-lg px-2.5 text-[13px] transition-colors duration-150',
                                isActive(item.href)
                                    ? 'bg-blue-50 font-semibold text-blue-800'
                                    : 'font-medium text-[#0F172A] hover:bg-slate-100',
                            ]"
                        >
                            <component
                                :is="item.icon"
                                :class="[
                                    'h-[17px] w-[17px] shrink-0',
                                    isActive(item.href) ? 'text-[#2563EB]' : 'text-[#64748B]',
                                ]"
                                :stroke-width="1.5"
                                aria-hidden="true"
                            />
                            <span class="min-w-0 flex-1 truncate">{{ item.label }}</span>
                        </Link>

                        <div
                            v-else
                            aria-disabled="true"
                            class="flex h-9 cursor-not-allowed items-center gap-2.5 rounded-lg px-2.5 text-[13px] font-medium text-[#64748B]"
                        >
                            <component
                                :is="item.icon"
                                class="h-[17px] w-[17px] shrink-0 text-slate-400"
                                :stroke-width="1.5"
                                aria-hidden="true"
                            />
                            <span class="min-w-0 flex-1 truncate">{{ item.label }}</span>
                            <BaseBadge v-if="item.badge" variant="neutral" size="sm">
                                {{ item.badge }}
                            </BaseBadge>
                        </div>
                    </template>
                </div>
            </nav>

            <footer class="shrink-0 border-t border-[#E2E8F0] px-3 py-3">
                <div v-if="authUser" class="flex items-center gap-2.5 px-1">
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border border-[#E2E8F0] bg-[#F8FAFC] text-[#64748B]">
                        <User class="h-4 w-4" :stroke-width="1.5" aria-hidden="true" />
                    </span>
                    <div class="min-w-0 flex-1">
                        <p class="truncate text-[13px] font-medium text-[#0F172A]">{{ authUser.name }}</p>
                        <p class="truncate text-[11px] text-[#64748B]">{{ authUser.role_label || authUser.role }}</p>
                    </div>
                    <button
                        type="button"
                        class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-lg text-[#64748B] transition-colors duration-150 hover:bg-slate-100 hover:text-[#DC2626]"
                        aria-label="Keluar dari akun"
                        title="Keluar"
                        @click="logout"
                    >
                        <LogOut class="h-4 w-4" :stroke-width="1.5" aria-hidden="true" />
                    </button>
                </div>

                <Link
                    v-else
                    href="/login"
                    class="flex h-9 items-center justify-center gap-2 rounded-lg border border-[#E2E8F0] bg-white px-3 text-[13px] font-medium text-[#0F172A] hover:bg-slate-50"
                >
                    <LogIn class="h-4 w-4 text-[#64748B]" :stroke-width="1.5" aria-hidden="true" />
                    <span>Masuk</span>
                </Link>
            </footer>
        </aside>

        <!-- Mobile Drawer Sidebar -->
        <Teleport to="body">
            <Transition
                enter-active-class="transition-opacity duration-150 ease-[cubic-bezier(0.23,1,0.32,1)]"
                enter-from-class="opacity-0"
                enter-to-class="opacity-100"
                leave-active-class="transition-opacity duration-120 ease-[cubic-bezier(0.23,1,0.32,1)]"
                leave-from-class="opacity-100"
                leave-to-class="opacity-0"
            >
                <div v-if="mobileMenuOpen" class="fixed inset-0 z-50 lg:hidden">
                    <div
                        class="fixed inset-0 bg-slate-900/40"
                        aria-hidden="true"
                        @click="closeMobileMenu"
                    />

                    <aside
                        ref="mobileDrawerRef"
                        tabindex="-1"
                        aria-label="Navigasi seluler"
                        class="fixed inset-y-0 left-0 z-10 flex w-[240px] flex-col border-r border-[#E2E8F0] bg-white outline-none"
                    >
                        <div class="flex h-14 shrink-0 items-center justify-between border-b border-[#E2E8F0] px-4">
                            <div class="flex items-center gap-2.5">
                                <span class="flex h-7 w-7 items-center justify-center rounded-lg border border-blue-200 bg-blue-50 text-[#2563EB]">
                                    <Store class="h-4 w-4" :stroke-width="1.5" aria-hidden="true" />
                                </span>
                                <span class="text-[14px] font-semibold text-[#0F172A]">
                                    {{ appInfo.name || 'POS Kios' }}
                                </span>
                            </div>
                            <button
                                type="button"
                                class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-[#64748B] hover:bg-slate-100 hover:text-[#0F172A]"
                                aria-label="Tutup menu navigasi"
                                @click="closeMobileMenu"
                            >
                                <X class="h-4 w-4" :stroke-width="1.5" aria-hidden="true" />
                            </button>
                        </div>

                        <nav class="flex-1 space-y-5 overflow-y-auto px-3 py-4">
                            <div v-for="group in resolvedNavGroups" :key="`mobile-${group.label}`" class="space-y-1">
                                <p class="px-2.5 pb-1 text-[11px] font-semibold uppercase tracking-wide text-[#64748B]">
                                    {{ group.label }}
                                </p>

                                <template v-for="item in group.items" :key="`mobile-${item.label}`">
                                    <Link
                                        v-if="item.href"
                                        :href="item.href"
                                        :aria-current="isActive(item.href) ? 'page' : undefined"
                                        :class="[
                                            'flex h-10 items-center gap-2.5 rounded-lg px-2.5 text-[13px] transition-colors duration-150',
                                            isActive(item.href)
                                                ? 'bg-blue-50 font-semibold text-blue-800'
                                                : 'font-medium text-[#0F172A] hover:bg-slate-100',
                                        ]"
                                        @click="closeMobileMenu"
                                    >
                                        <component
                                            :is="item.icon"
                                            :class="[
                                                'h-[17px] w-[17px] shrink-0',
                                                isActive(item.href) ? 'text-[#2563EB]' : 'text-[#64748B]',
                                            ]"
                                            :stroke-width="1.5"
                                            aria-hidden="true"
                                        />
                                        <span class="min-w-0 flex-1 truncate">{{ item.label }}</span>
                                    </Link>

                                    <div
                                        v-else
                                        aria-disabled="true"
                                        class="flex h-10 cursor-not-allowed items-center gap-2.5 rounded-lg px-2.5 text-[13px] font-medium text-[#64748B]"
                                    >
                                        <component
                                            :is="item.icon"
                                            class="h-[17px] w-[17px] shrink-0 text-slate-400"
                                            :stroke-width="1.5"
                                            aria-hidden="true"
                                        />
                                        <span class="min-w-0 flex-1 truncate">{{ item.label }}</span>
                                        <BaseBadge v-if="item.badge" variant="neutral" size="sm">
                                            {{ item.badge }}
                                        </BaseBadge>
                                    </div>
                                </template>
                            </div>
                        </nav>

                        <footer class="shrink-0 border-t border-[#E2E8F0] px-3 py-3">
                            <button
                                v-if="authUser"
                                type="button"
                                class="flex h-10 w-full items-center justify-center gap-2 rounded-lg border border-[#E2E8F0] bg-white px-3 text-[13px] font-medium text-[#DC2626] hover:bg-red-50"
                                @click="logout"
                            >
                                <LogOut class="h-4 w-4" :stroke-width="1.5" aria-hidden="true" />
                                <span>Keluar</span>
                            </button>
                            <Link
                                v-else
                                href="/login"
                                class="flex h-10 items-center justify-center gap-2 rounded-lg border border-[#E2E8F0] bg-white px-3 text-[13px] font-medium text-[#0F172A] hover:bg-slate-50"
                                @click="closeMobileMenu"
                            >
                                <LogIn class="h-4 w-4 text-[#64748B]" :stroke-width="1.5" aria-hidden="true" />
                                <span>Masuk</span>
                            </Link>
                        </footer>
                    </aside>
                </div>
            </Transition>
        </Teleport>

        <!-- Main Column -->
        <div class="flex min-h-screen min-w-0 flex-col lg:pl-[240px]">
            <header class="sticky top-0 z-20 flex h-14 shrink-0 items-center justify-between gap-3 border-b border-[#E2E8F0] bg-white px-4 sm:px-6">
                <div class="flex min-w-0 items-center gap-3">
                    <button
                        ref="menuTriggerRef"
                        type="button"
                        class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-lg border border-[#E2E8F0] bg-white text-[#0F172A] hover:bg-slate-50 lg:hidden"
                        aria-label="Buka menu navigasi"
                        :aria-expanded="mobileMenuOpen ? 'true' : 'false'"
                        @click="mobileMenuOpen = true"
                    >
                        <Menu class="h-4 w-4" :stroke-width="1.5" aria-hidden="true" />
                    </button>

                    <div class="min-w-0">
                        <h1 class="truncate text-[15px] font-semibold leading-tight text-[#0F172A]">
                            {{ title }}
                        </h1>
                        <p v-if="subtitle" class="truncate text-[12px] leading-tight text-[#64748B]">
                            {{ subtitle }}
                        </p>
                    </div>
                </div>

                <div class="flex shrink-0 items-center gap-2.5">
                    <slot name="actions" />
                    <span class="hidden text-[12px] text-[#64748B] sm:inline">
                        {{ timezoneLabel }} (WIT)
                    </span>
                </div>
            </header>

            <main id="main-content" class="min-w-0 flex-1 space-y-4 px-4 py-4 sm:px-6 sm:py-5">
                <div
                    v-if="activeSuccess"
                    role="status"
                    class="flex items-center justify-between gap-3 rounded-lg border border-emerald-200 bg-emerald-50 px-3.5 py-2.5 text-[13px] text-emerald-800"
                >
                    <div class="flex items-center gap-2">
                        <CheckCircle2 class="h-4 w-4 shrink-0 text-[#059669]" :stroke-width="1.5" aria-hidden="true" />
                        <span>{{ activeSuccess }}</span>
                    </div>
                    <button
                        type="button"
                        class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-md text-emerald-700 hover:bg-emerald-100"
                        aria-label="Tutup pemberitahuan"
                        @click="dismissedFlash.success = activeSuccess"
                    >
                        <X class="h-3.5 w-3.5" :stroke-width="1.5" aria-hidden="true" />
                    </button>
                </div>

                <div
                    v-if="activeError"
                    role="alert"
                    class="flex items-center justify-between gap-3 rounded-lg border border-red-200 bg-red-50 px-3.5 py-2.5 text-[13px] text-red-800"
                >
                    <div class="flex items-center gap-2">
                        <AlertCircle class="h-4 w-4 shrink-0 text-[#DC2626]" :stroke-width="1.5" aria-hidden="true" />
                        <span>{{ activeError }}</span>
                    </div>
                    <button
                        type="button"
                        class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-md text-red-700 hover:bg-red-100"
                        aria-label="Tutup peringatan"
                        @click="dismissedFlash.error = activeError"
                    >
                        <X class="h-3.5 w-3.5" :stroke-width="1.5" aria-hidden="true" />
                    </button>
                </div>

                <slot />
            </main>
        </div>
    </div>
</template>
