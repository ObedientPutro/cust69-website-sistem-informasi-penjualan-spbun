<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import AdminLayout from '@/Layouts/AdminLayout.vue';
import DatePicker from '@/Components/FormElements/DatePicker.vue';
import Button from '@/Components/Ui/Button.vue';

type CheckStatus = 'all' | 'checked' | 'unchecked';

interface Folder {
    key: string;
    bank_account_id: number | null;
    bank_name: string;
    account_number: string | null;
    account_holder: string | null;
    is_active: boolean | null;
    total_transactions: number;
    total_amount: number;
    checked_count: number;
    unchecked_count: number;
}

interface Photo {
    id: number;
    trx_code: string;
    transaction_date: string;
    transfer_date: string;
    is_repayment: boolean;
    bank_account_id: number | null;
    grand_total: number;
    payment_proof_url: string | null;
    ship_name: string | null;
    manager_name: string | null;
    operator_name: string | null;
    is_checked: boolean;
    is_backdate: boolean;
    review_token: string;
    transfer_checked_at: string | null;
    transfer_checked_by: number | null;
    checker_name: string | null;
}

interface PhotoPage {
    data: Photo[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
}

interface Filters {
    start_date: string;
    end_date: string;
    folder: string | null;
    status: CheckStatus;
}

const props = defineProps<{
    filters: Filters;
    summary: {
        total_folders: number;
        total_transactions: number;
        total_amount: number;
        checked_count: number;
        unchecked_count: number;
    };
    folders: Folder[];
    selectedFolder: Folder | null;
    transactions: PhotoPage | null;
}>();

const startDateInput = ref<string | Date | null>(props.filters.start_date);
const endDateInput = ref<string | Date | null>(props.filters.end_date);
const pickerConfig = { allowInput: false, altFormat: 'd/m/Y' };

const toDateString = (value: string | Date | null): string => {
    if (!value) return '';
    if (typeof value === 'string') return value;
    if (Number.isNaN(value.getTime())) return '';
    const yyyy = value.getFullYear();
    const mm = String(value.getMonth() + 1).padStart(2, '0');
    const dd = String(value.getDate()).padStart(2, '0');
    return [yyyy, mm, dd].join('-');
};

const startDate = computed(() => toDateString(startDateInput.value));
const endDate = computed(() => toDateString(endDateInput.value));
const invalidRange = computed(() =>
    !!startDate.value && !!endDate.value && endDate.value < startDate.value
);
const canApplyDate = computed(() =>
    !!startDate.value && !!endDate.value && !invalidRange.value
);
const loading = ref(false);
const errorMessage = ref('');
const savingCheck = ref(false);
const reviewNotice = ref('');
const dialog = ref<HTMLDialogElement | null>(null);
const closeButton = ref<HTMLButtonElement | null>(null);
const folderHeading = ref<HTMLElement | null>(null);
const activeIndex = ref<number | null>(null);
const brokenImages = ref(new Set<number>());
let previousFocus: HTMLElement | null = null;
let previousOverflow = '';
let bodyLocked = false;
const slideDirection = ref<'next' | 'previous'>('next');
const heldPhoto = ref<Photo | null>(null);
const heldPosition = ref<number | null>(null);
const dragOffset = ref(0);
const dragging = ref(false);
let pointerStart: { id: number; x: number; y: number; width: number } | null = null;
let navigationLockedUntil = 0;
let lastWheelAt = 0;
let wheelTotal = 0;
let wheelConsumed = false;

const photos = computed(() => props.transactions?.data ?? []);
const currentPage = computed(() => props.transactions?.current_page ?? 1);
const lastPage = computed(() => props.transactions?.last_page ?? 1);
const activePhoto = computed(() =>
    activeIndex.value === null ? null : heldPhoto.value ?? photos.value[activeIndex.value] ?? null
);

const photoPosition = computed(() =>
    activeIndex.value === null
        ? 0
        : heldPosition.value ?? ((props.transactions?.from ?? 1) + activeIndex.value)
);

const canPrevious = computed(() =>
    activeIndex.value !== null && (activeIndex.value > 0 || currentPage.value > 1)
);
const canNext = computed(() =>
    activeIndex.value !== null &&
    (activeIndex.value < photos.value.length - 1 || currentPage.value < lastPage.value)
);

const statuses: { value: CheckStatus; label: string }[] = [
    { value: 'all', label: 'Semua' },
    { value: 'unchecked', label: 'Belum diperiksa' },
    { value: 'checked', label: 'Sudah diperiksa' },
];

const rupiah = (value: number) => new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
}).format(value);

const number = (value: number) => new Intl.NumberFormat('id-ID').format(value);

const dateLabel = (date: string) => {
    const [year, month, day] = date.split('-').map(Number);
    return new Intl.DateTimeFormat('id-ID', {
        day: 'numeric', month: 'long', year: 'numeric',
    }).format(new Date(year, month - 1, day));
};

// Backend mengirim waktu lokal aplikasi: YYYY-MM-DD HH:mm:ss.
const dateTimeLabel = (date: string | null) => {
    if (!date) return '-';
    const [day, time] = date.split(' ');
    return `${dateLabel(day)} • ${time?.slice(0, 5) ?? ''}`;
};

const progress = (folder: Folder) => folder.total_transactions > 0
    ? Math.round(folder.checked_count / folder.total_transactions * 100)
    : 0;

watch(
    () => [props.filters.start_date, props.filters.end_date],
    ([start, end]) => {
        startDateInput.value = start;
        endDateInput.value = end;
    }
);
watch(() => props.transactions, () => {
    brokenImages.value = new Set();
    // Browser Back/Forward tidak boleh meninggalkan viewer pada indeks lama.
    if (!loading.value && !savingCheck.value && dialog.value?.open) closeViewer(false);
});

const markBroken = (id: number) => {
    brokenImages.value = new Set([...brokenImages.value, id]);
};

const lockBody = () => {
    if (!bodyLocked) {
        previousOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';
        bodyLocked = true;
    }
};

const unlockBody = () => {
    if (bodyLocked) {
        document.body.style.overflow = previousOverflow;
        bodyLocked = false;
    }
};

const closeViewer = (restoreFocus = true) => {
    activeIndex.value = null;
    resetDrag();
    heldPhoto.value = null;
    heldPosition.value = null;
    navigationLockedUntil = 0;
    wheelConsumed = false;
    wheelTotal = 0;
    lastWheelAt = 0;
    if (dialog.value?.open) dialog.value.close();
    unlockBody();
    if (restoreFocus) {
        if (previousFocus?.isConnected) previousFocus.focus();
        else folderHeading.value?.focus();
    }
    previousFocus = null;
};

const openViewer = async (index: number) => {
    if (!photos.value[index] || loading.value || savingCheck.value) return;
    previousFocus = document.activeElement as HTMLElement | null;
    activeIndex.value = index;
    heldPhoto.value = null;
    heldPosition.value = null;
    slideDirection.value = 'next';
    resetDrag();
    navigationLockedUntil = 0;
    wheelConsumed = false;
    wheelTotal = 0;
    lastWheelAt = 0;
    reviewNotice.value = '';
    errorMessage.value = '';
    await nextTick();
    if (!dialog.value || activeIndex.value === null) return;
    if (!dialog.value.open) dialog.value.showModal();
    lockBody();
    closeButton.value?.focus();
};

const visitGallery = (
    filters: Filters,
    page = 1,
    viewerEdge: 'first' | 'last' | null = null,
) => {
    if (loading.value || savingCheck.value) return;
    if (!viewerEdge) {
        closeViewer(false);
    } else {
        // Pertahankan foto lama selama request lintas halaman.
        heldPhoto.value = activePhoto.value;
        heldPosition.value = photoPosition.value;
    }
    loading.value = true;
    errorMessage.value = '';

    router.get(route('transfer-gallery.index'), {
        start_date: filters.start_date,
        end_date: filters.end_date,
        ...(filters.folder ? { folder: filters.folder } : {}),
        status: filters.status,
        page,
    }, {
        preserveState: true,
        preserveScroll: true,
        onSuccess: async () => {
            await nextTick();
            if (viewerEdge && dialog.value?.open) {
                // Tetap di viewer ketika melewati batas halaman.
                if (photos.value.length > 0) {
                    activeIndex.value = viewerEdge === 'first' ? 0 : photos.value.length - 1;
                    heldPhoto.value = null;
                    heldPosition.value = null;
                    navigationLockedUntil = performance.now() + 290;
                } else {
                    closeViewer();
                }
            }
        },
        onError: () => {
            errorMessage.value = 'Data galeri tidak dapat dimuat. Silakan coba kembali.';
        },
        onFinish: () => {
            loading.value = false;
            heldPhoto.value = null;
            heldPosition.value = null;
        },
    });
};

const applyDate = () => {
    if (!canApplyDate.value) return;
    visitGallery({
        start_date: startDate.value,
        end_date: endDate.value,
        folder: null,
        status: 'all',
    });
};

const openFolder = (folder: Folder) => {
    visitGallery({ ...props.filters, folder: folder.key, status: 'all' });
};

const backToFolders = () => {
    visitGallery({ ...props.filters, folder: null, status: 'all' });
};

const setStatus = (status: CheckStatus) => {
    if (status !== props.filters.status) visitGallery({ ...props.filters, status });
};

const changePage = (page: number) => {
    if (page >= 1 && page <= lastPage.value && page !== currentPage.value) {
        visitGallery(props.filters, page);
    }
};

const movePhoto = (direction: -1 | 1) => {
    if (
        activeIndex.value === null || loading.value || savingCheck.value ||
        performance.now() < navigationLockedUntil
    ) return;
    if ((direction === -1 && !canPrevious.value) || (direction === 1 && !canNext.value)) return;

    slideDirection.value = direction === 1 ? 'next' : 'previous';
    navigationLockedUntil = performance.now() + 290;
    reviewNotice.value = '';
    errorMessage.value = '';
    const nextIndex = activeIndex.value + direction;
    if (nextIndex >= 0 && nextIndex < photos.value.length) {
        activeIndex.value = nextIndex;
    } else if (direction === 1 && canNext.value) {
        visitGallery(props.filters, currentPage.value + 1, 'first');
    } else if (direction === -1 && canPrevious.value) {
        visitGallery(props.filters, currentPage.value - 1, 'last');
    }
};

const updateCheck = () => {
    const photo = activePhoto.value;
    if (!photo || savingCheck.value || loading.value) return;
    if (!photo.is_checked && (!photo.payment_proof_url || brokenImages.value.has(photo.id))) return;

    const nextChecked = !photo.is_checked;
    const oldIndex = activeIndex.value ?? 0;
    savingCheck.value = true;
    slideDirection.value = 'next';
    errorMessage.value = '';
    reviewNotice.value = '';

    router.patch(route('transfer-gallery.check', { transaction: photo.id }), {
        checked: nextChecked,
        review_token: photo.review_token,
        start_date: props.filters.start_date,
        end_date: props.filters.end_date,
        folder: props.filters.folder,
        status: props.filters.status,
        page: currentPage.value,
    }, {
        preserveState: true,
        preserveScroll: true,
        onSuccess: async () => {
            await nextTick();
            reviewNotice.value = nextChecked
                ? 'Pemeriksaan berhasil disimpan.'
                : 'Pemeriksaan berhasil dibatalkan.';

            if (dialog.value?.open) {
                if (!photos.value.length) {
                    closeViewer();
                    return;
                }
                const index = photos.value.findIndex(item => item.id === photo.id);
                // Saat filter status aktif, foto dapat keluar dari hasil setelah disimpan.
                activeIndex.value = index >= 0
                    ? index
                    : Math.min(oldIndex, photos.value.length - 1);
            }
        },
        onError: async (errors) => {
            errorMessage.value = errors.checked
                || errors.review_token
                || 'Pemeriksaan tidak dapat disimpan. Silakan coba kembali.';
            await nextTick();
            if (dialog.value?.open) {
                const index = photos.value.findIndex(item => item.id === photo.id);
                if (index >= 0) activeIndex.value = index;
                else closeViewer();
            }
        },
        onFinish: () => { savingCheck.value = false; },
    });
};

const statusCount = (status: CheckStatus) => {
    const folder = props.selectedFolder;
    if (!folder) return 0;
    if (status === 'checked') return folder.checked_count;
    if (status === 'unchecked') return folder.unchecked_count;
    return folder.total_transactions;
};

const handleKeydown = (event: KeyboardEvent) => {
    if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
        event.preventDefault();
        movePhoto(event.key === 'ArrowLeft' ? -1 : 1);
    }
};

// Pointer Events mendukung touch, mouse, dan stylus.
const resetDrag = () => {
    pointerStart = null;
    dragging.value = false;
    dragOffset.value = 0;
};

const handlePointerDown = (event: PointerEvent) => {
    if (loading.value || savingCheck.value || !event.isPrimary ||
        activeIndex.value === null || performance.now() < navigationLockedUntil ||
        (event.pointerType === 'mouse' && event.button !== 0)) return;

    const surface = event.currentTarget as HTMLElement;
    pointerStart = { id: event.pointerId, x: event.clientX, y: event.clientY, width: surface.clientWidth };
    surface.setPointerCapture(event.pointerId);
};

const handlePointerMove = (event: PointerEvent) => {
    if (!pointerStart || event.pointerId !== pointerStart.id) return;
    const dx = event.clientX - pointerStart.x;
    const dy = event.clientY - pointerStart.y;
    if (!dragging.value) {
        if (Math.abs(dy) > Math.abs(dx) && Math.abs(dy) > 10) {
            resetDrag();
            return;
        }
        if (Math.abs(dx) < 8 || Math.abs(dx) <= Math.abs(dy)) return;
        dragging.value = true;
    }

    const atEdge = (dx > 0 && !canPrevious.value) || (dx < 0 && !canNext.value);
    const maxDistance = pointerStart.width * 0.45;
    const offset = Math.max(-maxDistance, Math.min(maxDistance, dx));
    dragOffset.value = atEdge ? offset * 0.25 : offset;
};

const handlePointerUp = (event: PointerEvent) => {
    if (!pointerStart || event.pointerId !== pointerStart.id) return;
    const dx = event.clientX - pointerStart.x;
    const dy = event.clientY - pointerStart.y;
    const shouldNavigate = dragging.value && Math.abs(dx) >= 55 && Math.abs(dx) > Math.abs(dy) * 1.2;
    resetDrag();
    const surface = event.currentTarget as HTMLElement;
    if (surface.hasPointerCapture(event.pointerId)) surface.releasePointerCapture(event.pointerId);
    if (shouldNavigate) movePhoto(dx < 0 ? 1 : -1);
};

// Trackpad: satu navigasi per gesture scroll horizontal.
const handleWheel = (event: WheelEvent) => {
    if (event.ctrlKey || event.metaKey) return;
    const dx = event.shiftKey && !event.deltaX ? event.deltaY : event.deltaX;
    const dy = event.shiftKey ? 0 : event.deltaY;
    if (!dx || Math.abs(dx) <= Math.abs(dy)) return;

    event.preventDefault();
    const now = performance.now();
    if (now - lastWheelAt > 180) {
        wheelTotal = 0;
        wheelConsumed = false;
    }
    lastWheelAt = now;

    if (wheelConsumed || loading.value || savingCheck.value) return;
    wheelTotal += dx * (event.deltaMode === 1 ? 16 : event.deltaMode === 2 ? 400 : 1);
    if (Math.abs(wheelTotal) >= 60) {
        wheelConsumed = true;
        movePhoto(wheelTotal > 0 ? 1 : -1);
    }
};

const handleViewerImageError = (event: Event) => {
    const id = Number((event.currentTarget as HTMLImageElement).dataset.photoId);
    if (Number.isFinite(id)) markBroken(id);
};

onBeforeUnmount(() => {
    if (dialog.value?.open) dialog.value.close();
    unlockBody();
});
</script>

<template>
    <Head title="Galeri Bukti Transfer" />
    <AdminLayout>
        <div class="space-y-6" :aria-busy="loading || savingCheck">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 class="text-2xl font-bold text-gray-800 dark:text-white">
                        Galeri Bukti Transfer
                    </h1>
                    <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">
                        {{ filters.start_date === filters.end_date
                        ? dateLabel(filters.start_date)
                        : dateLabel(filters.start_date) + ' – ' + dateLabel(filters.end_date) }}
                    </p>
                </div>
                <form class="w-full sm:w-auto" @submit.prevent="applyDate">
                    <div class="flex flex-wrap items-end gap-2">
                        <div class="min-w-[130px] flex-1 sm:w-40 sm:flex-none">
                            <DatePicker
                                v-model="startDateInput"
                                label="Tanggal mulai"
                                placeholder="Mulai"
                                :config="pickerConfig"
                                :disabled="loading || savingCheck"
                                required
                            />
                        </div>
                        <div class="min-w-[130px] flex-1 sm:w-40 sm:flex-none">
                            <DatePicker
                                v-model="endDateInput"
                                label="Tanggal akhir"
                                placeholder="Sampai"
                                :config="pickerConfig"
                                :disabled="loading || savingCheck"
                                required
                            />
                        </div>
                        <button type="submit" :disabled="loading || savingCheck || !canApplyDate" class="h-11 rounded-lg bg-brand-500 px-5 text-sm font-medium text-white hover:bg-brand-600 disabled:opacity-50">
                            Tampilkan
                        </button>
                    </div>
                    <p v-if="invalidRange" role="alert" class="mt-2 text-xs text-red-600 dark:text-red-400">
                        Tanggal akhir tidak boleh sebelum tanggal mulai.
                    </p>
                </form>
            </div>

            <div v-if="reviewNotice && !activePhoto" role="status" class="rounded-lg border border-green-200 bg-green-50 p-3 text-sm text-green-700 dark:border-green-900 dark:bg-green-900/20 dark:text-green-300">{{ reviewNotice }}</div>
            <div v-if="errorMessage" role="alert" class="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700 dark:border-red-900 dark:bg-red-900/20 dark:text-red-300">
                {{ errorMessage }}
            </div>
            <p v-if="loading" role="status" class="text-sm text-gray-500 dark:text-gray-400">
                Memuat galeri...
            </p>

            <!-- Ringkasan seluruh rekening pada tanggal terpilih -->
            <div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
                <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
                    <p class="text-sm text-gray-500 dark:text-gray-400">Bukti transfer</p>
                    <p class="mt-2 text-2xl font-bold text-gray-800 dark:text-white">{{ number(summary.total_transactions) }}</p>
                </div>
                <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
                    <p class="text-sm text-gray-500 dark:text-gray-400">Total transfer</p>
                    <p class="mt-2 break-words text-lg font-bold text-gray-800 dark:text-white sm:text-2xl">{{ rupiah(summary.total_amount) }}</p>
                </div>
                <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
                    <p class="text-sm text-gray-500 dark:text-gray-400">Sudah diperiksa</p>
                    <p class="mt-2 text-2xl font-bold text-green-600 dark:text-green-400">{{ number(summary.checked_count) }}</p>
                </div>
                <div class="rounded-xl border border-gray-200 bg-white p-4 dark:border-gray-800 dark:bg-gray-900">
                    <p class="text-sm text-gray-500 dark:text-gray-400">Belum diperiksa</p>
                    <p class="mt-2 text-2xl font-bold text-amber-600 dark:text-amber-400">{{ number(summary.unchecked_count) }}</p>
                </div>
            </div>

            <!-- Root: folder virtual berdasarkan ID rekening -->
            <section v-if="!selectedFolder" class="space-y-4">
                <h2 class="text-lg font-bold text-gray-800 dark:text-white">
                    Rekening tujuan
                    <span class="ml-1 text-sm font-normal text-gray-500">({{ number(summary.total_folders) }})</span>
                </h2>
                <div v-if="folders.length === 0" class="rounded-2xl border border-dashed border-gray-300 bg-white p-12 text-center dark:border-gray-700 dark:bg-gray-900">
                    <p class="font-semibold text-gray-700 dark:text-gray-200">Belum ada bukti transfer</p>
                    <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">Pilih tanggal lain untuk melihat transaksi.</p>
                </div>
                <div v-else class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
                    <button
                        v-for="folder in folders"
                        :key="folder.key"
                        type="button"
                        :disabled="loading || savingCheck"
                        class="overflow-hidden rounded-2xl border border-gray-200 bg-white p-5 text-left transition hover:border-brand-400 hover:shadow-md focus-visible:outline-2 focus-visible:outline-brand-500 disabled:opacity-60 dark:border-gray-800 dark:bg-gray-900"
                        @click="openFolder(folder)"
                    >
                        <div class="mb-4 flex items-start justify-between gap-2">
                            <svg class="h-11 w-11 shrink-0 text-amber-400" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                                <path d="M2 5a2 2 0 0 1 2-2h5.17a2 2 0 0 1 1.42.59L12 5h8a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5z"/>
                            </svg>
                            <span v-if="folder.key === 'unassigned'" class="rounded-full bg-amber-100 px-2 py-1 text-xs font-medium text-amber-700 dark:bg-amber-900/40 dark:text-amber-300">Data lama</span>
                            <span v-else-if="folder.is_active === false" class="rounded-full bg-gray-100 px-2 py-1 text-xs text-gray-600 dark:bg-gray-800 dark:text-gray-400">Nonaktif</span>
                        </div>
                        <h3 class="break-words text-lg font-bold text-gray-800 dark:text-white">{{ folder.bank_name }}</h3>
                        <p v-if="folder.account_number" class="mt-1 break-all text-sm text-gray-600 dark:text-gray-300">{{ folder.account_number }}</p>
                        <p v-if="folder.account_holder" class="mt-1 break-words text-xs text-gray-500 dark:text-gray-400">{{ folder.account_holder }}</p>
                        <div class="mt-5 border-t border-gray-100 pt-3 dark:border-gray-800">
                            <p class="text-sm text-gray-500 dark:text-gray-400">{{ number(folder.total_transactions) }} bukti transfer</p>
                            <p class="mt-1 text-lg font-semibold text-gray-800 dark:text-white">{{ rupiah(folder.total_amount) }}</p>
                            <div class="mt-4 h-2 overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800" role="progressbar" :aria-label="'Progress pencocokan ' + folder.bank_name" :aria-valuenow="progress(folder)" aria-valuemin="0" aria-valuemax="100">
                                <div class="h-full rounded-full bg-green-500" :style="{ width: progress(folder) + '%' }"></div>
                            </div>
                            <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">{{ folder.checked_count }}/{{ folder.total_transactions }} diperiksa</p>
                        </div>
                    </button>
                </div>
            </section>

            <!-- Isi folder terpilih, hanya satu halaman foto dimuat -->
            <section v-else class="space-y-4">
                <div class="overflow-hidden rounded-2xl border border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-900">
                    <div class="flex flex-col gap-4 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                        <div class="flex min-w-0 flex-wrap items-center gap-4">
                            <Button type="button" variant="outline" size="sm" :disabled="loading || savingCheck" @click="backToFolders">
                                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m12 19-7-7 7-7M5 12h14"/></svg>
                                Semua Rekening
                            </Button>
                            <div class="min-w-0 sm:border-l sm:border-gray-200 sm:pl-4 dark:sm:border-gray-700">
                                <h2 ref="folderHeading" tabindex="-1" class="break-words text-lg font-bold text-gray-800 dark:text-white">{{ selectedFolder.bank_name }}</h2>
                                <p v-if="selectedFolder.account_number" class="mt-1 break-all text-sm text-gray-500 dark:text-gray-400">{{ selectedFolder.account_number }} · {{ selectedFolder.account_holder }}</p>
                                <p v-else class="mt-1 text-sm text-gray-500 dark:text-gray-400">Rekening tujuan belum ditentukan</p>
                            </div>
                        </div>
                        <div class="shrink-0 sm:text-right">
                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ number(selectedFolder.total_transactions) }} bukti transfer</p>
                            <p class="mt-1 text-lg font-semibold text-gray-800 dark:text-white">{{ rupiah(selectedFolder.total_amount) }}</p>
                        </div>
                    </div>
                    <div class="flex flex-col gap-3 border-t border-gray-100 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-5 dark:border-gray-800">
                        <div class="flex items-center gap-3">
                            <h3 class="text-sm font-semibold text-gray-800 dark:text-gray-200">Bukti transfer</h3>
                            <p class="text-xs text-gray-500 dark:text-gray-400">{{ selectedFolder.checked_count }}/{{ selectedFolder.total_transactions }} diperiksa</p>
                        </div>
                        <div class="grid w-full grid-cols-3 gap-1 rounded-lg border border-gray-200 bg-gray-50 p-1 sm:w-auto dark:border-gray-700 dark:bg-gray-800" aria-label="Filter status pencocokan">
                            <button
                                v-for="option in statuses"
                                :key="option.value"
                                type="button"
                                :disabled="loading || savingCheck"
                                :aria-pressed="filters.status === option.value"
                                :class="filters.status === option.value ? 'bg-brand-500 text-white shadow-sm' : 'text-gray-600 hover:bg-white dark:text-gray-300 dark:hover:bg-gray-700'"
                                class="flex flex-col items-center justify-center gap-1 rounded-md px-2 py-2.5 text-xs font-medium transition disabled:opacity-60 sm:flex-row sm:px-3"
                                @click="setStatus(option.value)"
                            >
                                <span>{{ option.label }}</span>
                                <span :class="filters.status === option.value ? 'bg-white/20 text-white' : 'bg-gray-200 text-gray-700 dark:bg-gray-700 dark:text-gray-200'" class="rounded-full px-1.5 py-0.5 text-[10px] font-semibold">{{ statusCount(option.value) }}</span>
                            </button>
                        </div>
                    </div>
                </div>

                <div v-if="photos.length === 0" class="rounded-2xl border border-dashed border-gray-300 bg-white p-12 text-center dark:border-gray-700 dark:bg-gray-900">
                    <p class="font-medium text-gray-700 dark:text-gray-200">Tidak ada foto untuk filter ini.</p>
                    <button v-if="currentPage > 1" type="button" class="mt-3 text-sm text-brand-600 hover:underline dark:text-brand-400" :disabled="loading || savingCheck" @click="changePage(lastPage)">Kembali ke halaman terakhir</button>
                    <button v-else-if="filters.status !== 'all'" type="button" class="mt-3 text-sm text-brand-600 hover:underline dark:text-brand-400" :disabled="loading || savingCheck" @click="setStatus('all')">Tampilkan semua</button>
                </div>

                <div v-else class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-3 2xl:grid-cols-5">
                    <button
                        v-for="(photo, index) in photos"
                        :key="photo.id"
                        type="button"
                        :disabled="loading || savingCheck"
                        :aria-label="'Buka bukti transfer ' + photo.trx_code"
                        class="group overflow-hidden rounded-xl border border-gray-200 bg-white text-left shadow-sm transition hover:border-brand-400 hover:shadow-md focus-visible:outline-2 focus-visible:outline-brand-500 disabled:opacity-60 dark:border-gray-800 dark:bg-gray-900"
                        @click="openViewer(index)"
                    >
                        <div class="relative aspect-square overflow-hidden border-b border-gray-100 bg-gray-100 dark:border-gray-800 dark:bg-gray-800">
                            <img v-if="photo.payment_proof_url && !brokenImages.has(photo.id)" :src="photo.payment_proof_url" :alt="'Bukti transfer ' + photo.trx_code" loading="lazy" decoding="async" class="h-full w-full object-contain" @error="markBroken(photo.id)" />
                            <div v-else class="flex h-full items-center justify-center p-3 text-center text-sm text-gray-500 dark:text-gray-400">Foto tidak tersedia</div>
                            <span class="absolute right-2 top-2 rounded-full px-2 py-1 text-[11px] font-medium" :class="photo.is_checked ? 'bg-green-100 text-green-800' : 'bg-amber-100 text-amber-800'">
                                {{ photo.is_checked ? 'Diperiksa' : 'Belum' }}
                            </span>
                        </div>
                        <div class="space-y-1 p-3">
                            <p class="break-words text-sm font-bold text-gray-800 dark:text-white">{{ rupiah(photo.grand_total) }}</p>
                            <p class="truncate text-xs text-gray-600 dark:text-gray-300">{{ photo.ship_name || photo.manager_name || '-' }}</p>
                            <p class="truncate text-xs text-gray-500">{{ photo.trx_code }} · {{ photo.transfer_date.slice(11, 16) }}</p>
                            <p v-if="photo.is_repayment" class="text-[11px] font-medium text-brand-600 dark:text-brand-400">Pelunasan Piutang</p>
                            <p v-else-if="photo.is_backdate" class="text-[11px] font-medium text-amber-700 dark:text-amber-300">Transaksi lampau</p>
                        </div>
                    </button>
                </div>
                <div v-if="transactions && transactions.total > 0" class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-200 pt-4 dark:border-gray-800">
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        {{ transactions.from ?? 0 }}–{{ transactions.to ?? 0 }} dari {{ number(transactions.total) }} foto
                    </p>
                    <div class="flex items-center gap-2">
                        <button type="button" :disabled="loading || savingCheck || currentPage <= 1" class="rounded-lg border border-gray-300 px-3 py-2 text-sm text-gray-700 disabled:opacity-40 dark:border-gray-700 dark:text-gray-200" @click="changePage(currentPage - 1)">Sebelumnya</button>
                        <span class="text-sm text-gray-500 dark:text-gray-400">{{ currentPage }} / {{ lastPage }}</span>
                        <button type="button" :disabled="loading || savingCheck || currentPage >= lastPage" class="rounded-lg border border-gray-300 px-3 py-2 text-sm text-gray-700 disabled:opacity-40 dark:border-gray-700 dark:text-gray-200" @click="changePage(currentPage + 1)">Berikutnya</button>
                    </div>
                </div>
            </section>
        </div>

        <!-- Native modal: top layer, keyboard, focus trap, swipe, navigasi antar halaman. -->
        <dialog
            ref="dialog"
            aria-label="Bukti transfer"
            class="gallery-dialog fixed inset-0 m-0 h-full max-h-none w-full max-w-none overflow-hidden bg-gray-50 p-0 text-gray-800 dark:bg-gray-950 dark:text-white"
            @cancel.prevent="closeViewer()"
            @keydown="handleKeydown"
        >
            <div v-if="activePhoto" class="flex h-full min-h-0 flex-col">
                <header class="flex shrink-0 items-center justify-between gap-3 border-b border-gray-200 dark:border-white/10 px-4 py-3">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-semibold">{{ selectedFolder?.bank_name }} · {{ activePhoto.trx_code }}</p>
                        <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ photoPosition }} / {{ transactions?.total ?? 0 }}</p>
                    </div>
                    <button ref="closeButton" type="button" aria-label="Tutup foto" class="rounded-lg bg-gray-200 p-2 text-gray-700 hover:bg-gray-300 dark:bg-white/10 dark:text-white dark:hover:bg-white/20" @click="closeViewer()">
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
                    </button>
                </header>
                <div v-if="errorMessage" role="alert" class="shrink-0 bg-red-50 px-4 py-2 text-sm text-red-700 dark:bg-red-900 dark:text-red-100">{{ errorMessage }}</div>
                <div v-else-if="reviewNotice" role="status" class="shrink-0 bg-green-50 px-4 py-2 text-sm text-green-700 dark:bg-green-900 dark:text-green-100">{{ reviewNotice }}</div>
                <div class="relative flex min-h-0 flex-1 items-center justify-center overflow-hidden">
                    <div
                        class="photo-swipe absolute inset-0 select-none overflow-hidden"
                        :class="dragging ? 'cursor-grabbing' : 'cursor-grab'"
                        @pointerdown="handlePointerDown"
                        @pointermove="handlePointerMove"
                        @pointerup="handlePointerUp"
                        @pointercancel="resetDrag"
                        @lostpointercapture="resetDrag"
                        @wheel="handleWheel"
                    >
                        <div
                            class="drag-frame absolute inset-0"
                            :class="{ 'is-dragging': dragging }"
                            :style="{ transform: 'translate3d(' + dragOffset + 'px, 0, 0)' }"
                        >
                            <Transition :name="'photo-slide-' + slideDirection">
                                <div :key="activePhoto.id" class="photo-slide absolute inset-0 flex items-center justify-center px-10 sm:px-16">
                                    <img
                                        v-if="activePhoto.payment_proof_url && !brokenImages.has(activePhoto.id)"
                                        :src="activePhoto.payment_proof_url"
                                        :data-photo-id="activePhoto.id"
                                        :alt="'Bukti transfer ' + activePhoto.trx_code"
                                        class="max-h-full max-w-full select-none object-contain"
                                        draggable="false"
                                        @error="handleViewerImageError"
                                    />
                                    <p v-else class="text-center text-gray-500 dark:text-gray-400">Foto tidak dapat ditampilkan.</p>
                                </div>
                            </Transition>
                        </div>
                    </div>
                    <button type="button" aria-label="Foto sebelumnya" :disabled="loading || savingCheck || !canPrevious" class="absolute z-10 left-2 top-1/2 -translate-y-1/2 rounded-full bg-white p-2 text-gray-700 shadow-sm ring-1 ring-gray-200 hover:bg-gray-100 dark:bg-white/15 dark:text-white dark:ring-0 dark:hover:bg-white/25 disabled:opacity-25 sm:left-5" @click="movePhoto(-1)">
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m15 18-6-6 6-6"/></svg>
                    </button>
                    <button type="button" aria-label="Foto berikutnya" :disabled="loading || savingCheck || !canNext" class="absolute z-10 right-2 top-1/2 -translate-y-1/2 rounded-full bg-white p-2 text-gray-700 shadow-sm ring-1 ring-gray-200 hover:bg-gray-100 dark:bg-white/15 dark:text-white dark:ring-0 dark:hover:bg-white/25 disabled:opacity-25 sm:right-5" @click="movePhoto(1)">
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m9 6 6 6-6 6"/></svg>
                    </button>
                    <div v-if="loading" role="status" class="absolute inset-0 z-20 flex items-center justify-center bg-white/70 text-sm text-gray-700 dark:bg-black/50 dark:text-white">Memuat foto...</div>
                </div>
                <footer class="max-h-[38%] shrink-0 overflow-y-auto border-t border-gray-200 bg-white px-3 py-3 sm:px-8 sm:py-4 dark:border-white/10 dark:bg-gray-900">
                    <div class="mx-auto grid max-w-4xl grid-cols-[minmax(0,1fr)_minmax(0,1.05fr)] items-start gap-2 sm:grid-cols-[minmax(0,1fr)_auto] sm:gap-5">
                        <div class="min-w-0">
                            <p class="viewer-amount break-words font-bold" :class="{ 'viewer-amount-long': rupiah(activePhoto.grand_total).length > 14 }">{{ rupiah(activePhoto.grand_total) }}</p>
                            <p class="mt-1 break-words text-[10px] leading-snug text-gray-500 sm:text-xs dark:text-gray-400">{{ dateTimeLabel(activePhoto.transfer_date) }}</p>
                            <p class="mt-2 break-words leading-snug sm:text-sm" :class="((activePhoto.ship_name?.length || 0) + (activePhoto.manager_name?.length || 0)) > 24 ? 'text-[10px]' : 'text-xs'">{{ activePhoto.ship_name || '-' }} · {{ activePhoto.manager_name || '-' }}</p>
                            <p class="mt-1 break-words text-[10px] leading-snug text-gray-500 sm:text-xs dark:text-gray-400">{{ activePhoto.is_repayment ? 'Operator transaksi:' : 'Operator:' }} {{ activePhoto.operator_name || '-' }}</p>
                            <p v-if="activePhoto.is_repayment" class="mt-1 break-words text-[10px] font-medium text-brand-600 sm:text-xs dark:text-brand-400">Pelunasan Piutang</p>
                            <p v-else-if="activePhoto.is_backdate" class="mt-1 text-[10px] font-medium text-amber-700 sm:text-xs dark:text-amber-300">Transaksi lampau</p>
                        </div>
                        <div class="min-w-0">
                            <span class="inline-flex max-w-full rounded-full px-2 py-1 text-[11px] font-medium leading-tight sm:px-3 sm:text-sm" :class="activePhoto.is_checked ? 'bg-green-100 text-green-700 dark:bg-green-500/20 dark:text-green-300' : 'bg-amber-100 text-amber-700 dark:bg-amber-500/20 dark:text-amber-300'">
                                {{ activePhoto.is_checked ? 'Sudah diperiksa' : 'Belum diperiksa' }}
                            </span>
                            <p v-if="activePhoto.is_checked" class="mt-1.5 break-words text-[10px] leading-snug text-gray-500 sm:text-xs dark:text-gray-400">{{ activePhoto.checker_name || '-' }} · {{ dateTimeLabel(activePhoto.transfer_checked_at) }}</p>
                            <button
                                type="button"
                                role="checkbox"
                                :aria-checked="activePhoto.is_checked"
                                :disabled="savingCheck || loading || (!activePhoto.is_checked && (!activePhoto.payment_proof_url || brokenImages.has(activePhoto.id)))"
                                :class="activePhoto.is_checked ? 'border-gray-300 bg-white text-gray-700 hover:bg-gray-50 dark:border-white/25 dark:bg-white/10 dark:text-white dark:hover:bg-white/20' : 'border-green-500 bg-green-600 text-white hover:bg-green-500'"
                                class="viewer-check mt-2 flex min-h-10 w-full items-center justify-center gap-1.5 rounded-lg border px-2 py-2 font-semibold leading-tight disabled:opacity-50 sm:min-h-11 sm:w-auto sm:gap-2 sm:px-4"
                                @click="updateCheck"
                            >
                                <span :class="activePhoto.is_checked ? 'bg-green-500 border-green-500' : 'border-white/75'" class="flex h-4 w-4 shrink-0 items-center justify-center rounded border-2 sm:h-5 sm:w-5">
                                    <svg v-if="activePhoto.is_checked" class="h-4 w-4 text-white" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" aria-hidden="true"><path d="m5 12 4 4L19 6"/></svg>
                                </span>
                                <span class="min-w-0 text-center">{{ savingCheck ? 'Menyimpan...' : activePhoto.is_checked ? 'Batalkan pemeriksaan' : 'Tandai sudah diperiksa' }}</span>
                            </button>
                        </div>
                    </div>
                </footer>
            </div>
        </dialog>
    </AdminLayout>
</template>

<style scoped>
.gallery-dialog {
    height: 100dvh;
    width: 100vw;
}
.gallery-dialog::backdrop {
    background: rgba(0, 0, 0, 0.9);
}
.photo-swipe {
    touch-action: pan-y pinch-zoom;
}
.drag-frame {
    transition: transform 180ms ease-out;
}
.drag-frame.is-dragging {
    transition: none;
}
.photo-slide-next-enter-active,
.photo-slide-next-leave-active,
.photo-slide-previous-enter-active,
.photo-slide-previous-leave-active {
    transition: transform 280ms cubic-bezier(0.22, 1, 0.36, 1), opacity 280ms ease;
    will-change: transform, opacity;
    pointer-events: none;
}
.photo-slide-next-enter-from,
.photo-slide-previous-leave-to {
    transform: translate3d(100%, 0, 0);
    opacity: 0.5;
}
.photo-slide-next-leave-to,
.photo-slide-previous-enter-from {
    transform: translate3d(-100%, 0, 0);
    opacity: 0.5;
}
.viewer-amount {
    font-size: clamp(15px, 4.4vw, 20px);
    line-height: 1.2;
}
.viewer-amount-long {
    font-size: clamp(13px, 3.6vw, 17px);
}
.viewer-check {
    font-size: clamp(10px, 2.9vw, 12px);
}
@media (min-width: 640px) {
    .viewer-amount { font-size: 1.5rem; }
    .viewer-amount-long { font-size: 1.25rem; }
    .viewer-check { font-size: 0.875rem; }
}
@media (prefers-reduced-motion: reduce) {
    .photo-slide-next-enter-active,
    .photo-slide-next-leave-active,
    .photo-slide-previous-enter-active,
    .photo-slide-previous-leave-active,
    .drag-frame {
        transition-duration: 1ms;
    }
}
</style>
