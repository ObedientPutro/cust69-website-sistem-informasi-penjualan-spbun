<script setup lang="ts">
import TextInput from '@/Components/FormElements/TextInput.vue';
import ToggleSwitch from '@/Components/FormElements/ToggleSwitch.vue';
import DataTable from '@/Components/Tables/DataTable.vue';
import Alert from '@/Components/Ui/Alert.vue';
import Button from '@/Components/Ui/Button.vue';
import Modal from '@/Components/Ui/Modal.vue';
import { useSweetAlert } from '@/Composables/useSweetAlert';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

interface BankAccount {
    id: number;
    bank_name: string;
    account_number: string;
    account_holder: string;
    is_active: boolean;
    transactions_count: number;
}

interface FlashMessage {
    success?: string | null;
    error?: string | null;
    warning?: string | null;
}

defineProps<{
    bankAccounts: any;
    filters: any;
}>();

const swal = useSweetAlert();

// --- MODAL STATES ---
const isModalOpen = ref(false);
const isEditMode = ref(false);
const selectedBankAccount = ref<BankAccount | null>(null);
const pendingAction = ref<number | null>(null);
const formError = ref('');

// --- FORM ---
const form = useForm({
    bank_name: '',
    account_number: '',
    account_holder: '',
});

// --- TABLE CONFIG ---
const columns: {
    label: string;
    key: string;
    sortable?: boolean;
    align?: 'left' | 'center' | 'right';
}[] = [
    {
        label: 'Nama Bank',
        key: 'bank_name',
        sortable: true,
        align: 'left',
    },
    {
        label: 'Nomor Rekening',
        key: 'account_number',
        sortable: true,
        align: 'left',
    },
    {
        label: 'Nama Pemilik',
        key: 'account_holder',
        sortable: true,
        align: 'left',
    },
    {
        label: 'Transaksi',
        key: 'transactions_count',
        sortable: false,
        align: 'center',
    },
    {
        label: 'Status',
        key: 'is_active',
        sortable: true,
        align: 'center',
    },
];

// --- HELPERS ---
const hasTransactions = (bankAccount: BankAccount): boolean => {
    return Number(bankAccount.transactions_count) > 0;
};

// --- CREATE ---
const openCreateModal = () => {
    isEditMode.value = false;
    selectedBankAccount.value = null;

    form.reset();
    form.clearErrors();
    formError.value = '';

    isModalOpen.value = true;
};

// --- EDIT ---
const openEditModal = (bankAccount: BankAccount) => {
    if (hasTransactions(bankAccount)) return;

    isEditMode.value = true;
    selectedBankAccount.value = bankAccount;

    form.reset();
    form.clearErrors();
    formError.value = '';

    form.bank_name = bankAccount.bank_name;
    form.account_number = bankAccount.account_number;
    form.account_holder = bankAccount.account_holder;

    isModalOpen.value = true;
};

// --- CLOSE MODAL ---
const closeModal = () => {
    if (form.processing) return;

    isModalOpen.value = false;
    form.reset();
    form.clearErrors();
    formError.value = '';
    selectedBankAccount.value = null;
};

// --- SUBMIT MASTER ---
const submitMaster = () => {
    if (form.processing) return;

    if (isEditMode.value && !selectedBankAccount.value) return;

    formError.value = '';

    const routeName = isEditMode.value
        ? 'bank-accounts.update'
        : 'bank-accounts.save';

    const routeParam = isEditMode.value
        ? selectedBankAccount.value?.id
        : undefined;

    const method = isEditMode.value ? 'put' : 'post';

    form[method](route(routeName, routeParam), {
        preserveScroll: true,

        onSuccess: (response) => {
            const flash = response.props.flash as FlashMessage | undefined;

            // Redirect normal belum tentu operasi berhasil.
            if (flash?.error || !flash?.success) {
                formError.value =
                    flash?.error || 'Penyimpanan belum dapat dikonfirmasi.';

                return;
            }

            isModalOpen.value = false;

            form.reset();
            form.clearErrors();
            formError.value = '';
            selectedBankAccount.value = null;
        },
    });
};

// --- DELETE ---
const deleteBankAccount = async (bankAccount: BankAccount) => {
    if (hasTransactions(bankAccount)) return;
    if (pendingAction.value !== null) return;

    pendingAction.value = bankAccount.id;

    const result = await swal.confirm(
        'Hapus Rekening Bank?',
        `Rekening ${bankAccount.bank_name} - ${bankAccount.account_number} akan dihapus secara permanen.`,
    );

    if (!result.isConfirmed) {
        pendingAction.value = null;
        return;
    }

    router.delete(route('bank-accounts.delete', bankAccount.id), {
        preserveScroll: true,

        onError: () => {
            swal.toast('Gagal menghapus rekening bank.', 'error');
        },

        onFinish: () => {
            pendingAction.value = null;
        },
    });
};

// --- TOGGLE STATUS ---
const toggleStatus = (bankAccount: BankAccount) => {
    if (pendingAction.value !== null) return;

    pendingAction.value = bankAccount.id;

    router.patch(
        route('bank-accounts.toggle-status', bankAccount.id),
        {},
        {
            preserveScroll: true,

            onError: () => {
                swal.toast('Gagal mengubah status rekening.', 'error');
            },

            onFinish: () => {
                pendingAction.value = null;
            },
        },
    );
};
</script>

<template>
    <Head title="Master Rekening Bank" />

    <AdminLayout>
        <!-- PAGE HEADER -->
        <div
            class="mb-6 flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between"
        >
            <div>
                <h2 class="text-xl font-bold text-gray-800 dark:text-white">
                    Rekening Bank
                </h2>

                <p class="text-sm text-gray-500 dark:text-gray-400">
                    Kelola rekening tujuan pembayaran transfer pelanggan.
                </p>
            </div>
        </div>

        <!-- DATA TABLE -->
        <DataTable
            :rows="bankAccounts.data"
            :columns="columns"
            :filters="filters"
            :pagination="bankAccounts"
            searchInfo="Cari rekening bank..."
        >
            <!-- ADD BUTTON -->
            <template #actions>
                <Button
                    type="button"
                    size="sm"
                    variant="primary"
                    :disabled="pendingAction !== null"
                    @click="openCreateModal"
                >
                    <svg
                        class="h-5 w-5"
                        fill="none"
                        stroke="currentColor"
                        viewBox="0 0 24 24"
                    >
                        <path
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            stroke-width="2"
                            d="M12 4v16m8-8H4"
                        />
                    </svg>

                    Tambah Rekening
                </Button>
            </template>

            <!-- BANK NAME -->
            <template #cell-bank_name="{ row }">
                <span class="font-semibold text-gray-800 dark:text-white">
                    {{ row.bank_name }}
                </span>
            </template>

            <!-- ACCOUNT NUMBER -->
            <template #cell-account_number="{ row }">
                <span class="font-medium tabular-nums">
                    {{ row.account_number }}
                </span>
            </template>

            <!-- TRANSACTION COUNT -->
            <template #cell-transactions_count="{ row }">
                <span class="text-sm font-medium">
                    {{ row.transactions_count }}
                </span>
            </template>

            <!-- ACTIVE STATUS -->
            <template #cell-is_active="{ row }">
                <div class="flex justify-center">
                    <ToggleSwitch
                        :model-value="Boolean(row.is_active)"
                        :label="row.is_active ? 'Aktif' : 'Nonaktif'"
                        :disabled="pendingAction !== null"
                        @update:model-value="toggleStatus(row)"
                    />
                </div>
            </template>

            <!-- ROW ACTIONS -->
            <template #actions-row="{ row }">
                <div class="flex items-center justify-center gap-2">
                    <!-- EDIT -->
                    <button
                        type="button"
                        :disabled="
                            hasTransactions(row) || pendingAction !== null
                        "
                        @click="openEditModal(row)"
                        :title="
                            hasTransactions(row)
                                ? 'Rekening sudah digunakan dalam transaksi'
                                : 'Edit Rekening'
                        "
                        class="rounded-lg border border-orange-200 bg-orange-50 p-2 text-orange-600 transition hover:bg-orange-100 disabled:cursor-not-allowed disabled:opacity-40 dark:border-orange-500/20 dark:bg-orange-500/10 dark:text-orange-400 dark:hover:bg-orange-500/20"
                    >
                        <svg
                            class="h-5 w-5"
                            fill="none"
                            stroke="currentColor"
                            viewBox="0 0 24 24"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="2"
                                d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"
                            />
                        </svg>
                    </button>

                    <!-- DELETE -->
                    <button
                        type="button"
                        :disabled="
                            hasTransactions(row) || pendingAction !== null
                        "
                        @click="deleteBankAccount(row)"
                        :title="
                            hasTransactions(row)
                                ? 'Rekening sudah digunakan dalam transaksi'
                                : 'Hapus Rekening'
                        "
                        class="rounded-lg border border-red-200 bg-red-50 p-2 text-red-600 transition hover:bg-red-100 disabled:cursor-not-allowed disabled:opacity-40 dark:border-red-500/20 dark:bg-red-500/10 dark:text-red-400 dark:hover:bg-red-500/20"
                    >
                        <svg
                            class="h-5 w-5"
                            fill="none"
                            stroke="currentColor"
                            viewBox="0 0 24 24"
                        >
                            <path
                                stroke-linecap="round"
                                stroke-linejoin="round"
                                stroke-width="2"
                                d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"
                            />
                        </svg>
                    </button>
                </div>
            </template>
        </DataTable>

        <!-- CREATE / EDIT MODAL -->
        <Modal
            :show="isModalOpen"
            :title="isEditMode ? 'Edit Rekening Bank' : 'Tambah Rekening Bank'"
            maxWidth="lg"
            @close="closeModal"
        >
            <form @submit.prevent="submitMaster" class="space-y-5">
                <Alert
                    v-if="formError || Object.keys(form.errors).length > 0"
                    variant="error"
                    title="Gagal Menyimpan"
                    :message="formError || 'Mohon periksa kembali input Anda.'"
                />

                <TextInput
                    v-model="form.bank_name"
                    label="Nama Bank"
                    placeholder="Contoh: Bank Mandiri"
                    :error="form.errors.bank_name"
                    :disabled="form.processing"
                    required
                />

                <TextInput
                    v-model="form.account_number"
                    type="text"
                    label="Nomor Rekening"
                    placeholder="Masukkan nomor rekening"
                    :error="form.errors.account_number"
                    :disabled="form.processing"
                    required
                />

                <TextInput
                    v-model="form.account_holder"
                    label="Nama Pemilik Rekening"
                    placeholder="Masukkan nama pemilik rekening"
                    :error="form.errors.account_holder"
                    :disabled="form.processing"
                    required
                />

                <div
                    class="flex justify-end gap-3 border-t border-gray-200 pt-4 dark:border-gray-700"
                >
                    <Button
                        type="button"
                        variant="outline"
                        :disabled="form.processing"
                        @click="closeModal"
                    >
                        Batal
                    </Button>

                    <Button
                        type="submit"
                        variant="primary"
                        :processing="form.processing"
                    >
                        {{ isEditMode ? 'Simpan Perubahan' : 'Simpan Rekening' }}
                    </Button>
                </div>
            </form>
        </Modal>
    </AdminLayout>
</template>
