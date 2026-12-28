<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { Store } from 'lucide-vue-next';
import { BaseButton, BaseInput } from '../../Components/UI';

const form = useForm({
    login: '',
    password: '',
    remember: false,
});

function submit() {
    form.post('/login', {
        onFinish: () => {
            form.reset('password');
        },
    });
}
</script>

<template>
    <Head title="Masuk" />

    <div class="flex min-h-screen flex-col items-center justify-center bg-[#F8FAFC] px-4 py-10 text-[#0F172A]">
        <div class="w-full max-w-sm rounded-lg border border-[#E2E8F0] bg-white p-6">
            <div class="mb-6 flex items-center gap-2.5">
                <span class="flex h-8 w-8 items-center justify-center rounded-lg border border-blue-200 bg-blue-50 text-[#2563EB]">
                    <Store class="h-4 w-4" :stroke-width="1.5" aria-hidden="true" />
                </span>
                <div>
                    <h1 class="text-[15px] font-semibold leading-tight text-[#0F172A]">POS Kios</h1>
                    <p class="text-[12px] leading-tight text-[#64748B]">Masuk ke dashboard pemilik</p>
                </div>
            </div>

            <form class="space-y-4" @submit.prevent="submit">
                <BaseInput
                    v-model="form.login"
                    label="Username atau Email"
                    type="text"
                    autocomplete="username"
                    placeholder="owner atau owner@poskios.test"
                    :error="form.errors.login"
                    required
                />

                <BaseInput
                    v-model="form.password"
                    label="Kata Sandi"
                    type="password"
                    autocomplete="current-password"
                    placeholder="Masukkan kata sandi"
                    :error="form.errors.password"
                    required
                />

                <label class="flex items-center gap-2 text-[13px] text-[#0F172A]">
                    <input
                        v-model="form.remember"
                        type="checkbox"
                        class="h-4 w-4 rounded border-[#E2E8F0] accent-[#2563EB]"
                    >
                    <span>Ingat saya</span>
                </label>

                <BaseButton
                    type="submit"
                    variant="primary"
                    size="md"
                    block
                    :loading="form.processing"
                >
                    Masuk
                </BaseButton>
            </form>

            <div class="mt-5 border-t border-[#E2E8F0] pt-4 text-center">
                <Link
                    href="/"
                    class="text-[12px] font-medium text-[#64748B] hover:text-[#2563EB]"
                >
                    Kembali ke ringkasan awal
                </Link>
            </div>
        </div>
    </div>
</template>
