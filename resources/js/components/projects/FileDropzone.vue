<script setup>
import { ref, computed } from 'vue';

const props = defineProps({
    name: { type: String, default: 'attachments[]' },
    label: { type: String, default: 'Lampiran Berkas (Multiple)' },
    chunkUrl: { type: String, default: '' },
    chunkThreshold: { type: Number, default: 5 * 1024 * 1024 },
    chunkSize: { type: Number, default: 2 * 1024 * 1024 },
});

const isDragging = ref(false);
const files = ref([]); // small files (normal multipart)
const uploading = ref([]); // {id, name, size, mime, progress, status, result, error}
const fileInput = ref(null);

function formatBytes(bytes) {
    if (!bytes || bytes === 0) return '0 B';
    const k = 1024;
    const sizes = ['B', 'KB', 'MB', 'GB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    return parseFloat((bytes / Math.pow(k, i)).toFixed(1)) + ' ' + sizes[i];
}

function isVideo(file) {
    return (file.type || '').toLowerCase().startsWith('video/');
}

function shouldChunk(file) {
    return Boolean(props.chunkUrl) && (file.size >= props.chunkThreshold || isVideo(file));
}

function syncInput() {
    const dt = new DataTransfer();
    files.value.forEach(f => dt.items.add(f));
    if (fileInput.value) {
        fileInput.value.files = dt.files;
    }
}

async function uploadChunked(file, entry) {
    const totalChunks = Math.max(1, Math.ceil(file.size / props.chunkSize));
    const uploadId = `${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

    for (let index = 0; index < totalChunks; index++) {
        const start = index * props.chunkSize;
        const end = Math.min(start + props.chunkSize, file.size);
        const chunk = file.slice(start, end);

        const fd = new FormData();
        fd.append('upload_id', uploadId);
        fd.append('chunk_index', String(index));
        fd.append('total_chunks', String(totalChunks));
        fd.append('file_name', file.name);
        fd.append('chunk', chunk, file.name);

        const res = await fetch(props.chunkUrl, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': csrf,
                'Accept': 'application/json',
            },
            body: fd,
        });

        if (!res.ok) {
            let message = 'Upload gagal.';
            try {
                const data = await res.json();
                message = data.message || message;
            } catch (_) {}
            throw new Error(message);
        }

        const data = await res.json();
        entry.progress = Math.round(((index + 1) / totalChunks) * 100);

        if (data.completed) {
            entry.result = data;
            entry.status = 'done';
            return;
        }
    }

    throw new Error('Upload belum selesai.');
}

async function handleFiles(selected) {
    if (!selected.length) return;
    for (const file of selected) {
        if (shouldChunk(file)) {
            const entry = {
                id: `${Date.now()}-${Math.random().toString(36).slice(2, 8)}`,
                name: file.name,
                size: file.size,
                mime: file.type,
                progress: 0,
                status: 'uploading',
                result: null,
                error: null,
            };
            uploading.value.push(entry);
            try {
                await uploadChunked(file, entry);
            } catch (e) {
                entry.status = 'error';
                entry.error = e?.message || 'Upload gagal.';
            }
        } else {
            files.value.push(file);
        }
    }
    syncInput();
}

function onDrop(e) {
    isDragging.value = false;
    handleFiles(Array.from(e.dataTransfer?.files || []));
}

function onSelect(e) {
    handleFiles(Array.from(e.target?.files || []));
    if (fileInput.value) fileInput.value.value = '';
}

function removeFile(index) {
    files.value.splice(index, 1);
    syncInput();
}

function removeUpload(id) {
    uploading.value = uploading.value.filter(u => u.id !== id);
}

function reset() {
    files.value = [];
    uploading.value = [];
    if (fileInput.value) fileInput.value.value = '';
}

const hasItems = computed(() => files.value.length > 0 || uploading.value.length > 0);
const isUploading = computed(() => uploading.value.some(u => u.status === 'uploading'));

defineExpose({ reset, isUploading });
</script>

<template>
    <div class="space-y-2">
        <label v-if="label" class="block text-sm font-medium text-slate-700 dark:text-slate-300">{{ label }}</label>

        <input ref="fileInput" type="file" :name="name" multiple class="hidden" @change="onSelect" />

        <div
            @click="fileInput?.click()"
            @dragover.prevent="isDragging = true"
            @dragleave.prevent="isDragging = false"
            @drop.prevent="onDrop"
            class="group relative flex flex-col items-center justify-center rounded-xl border-2 border-dashed p-4 text-center transition cursor-pointer"
            :class="isDragging
                ? 'border-primary bg-blue-50/70 dark:border-primary dark:bg-blue-500/10'
                : 'border-slate-300 bg-slate-50/60 hover:border-primary hover:bg-blue-50/30 dark:border-slate-700 dark:bg-slate-800/40 dark:hover:border-slate-600 dark:hover:bg-slate-800/80'">
            <div class="flex h-10 w-10 items-center justify-center rounded-full bg-white text-slate-500 shadow-xs transition group-hover:scale-105 dark:bg-slate-700 dark:text-slate-300">
                <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12" />
                </svg>
            </div>
            <p class="mt-2 text-xs font-semibold text-slate-700 dark:text-slate-200">
                <span class="text-primary hover:underline">Klik untuk pilih</span> atau seret & lepas berkas ke sini
            </p>
            <p class="text-[11px] text-slate-400">File kecil upload biasa. Video/file besar (>= 5MB) otomatis upload chunk.</p>
        </div>

        <div v-if="hasItems" class="flex max-h-44 flex-col gap-1.5 overflow-y-auto pt-1">
            <div v-for="(f, idx) in files" :key="`file-${idx}-${f.name}`" class="flex items-center justify-between rounded-lg border border-slate-200 bg-slate-100/80 px-2.5 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800">
                <div class="mr-2 flex items-center gap-2 truncate">
                    <svg class="h-4 w-4 shrink-0 text-primary" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" /></svg>
                    <span class="truncate font-medium text-slate-800 dark:text-slate-200">{{ f.name }}</span>
                    <span class="shrink-0 text-slate-400">({{ formatBytes(f.size) }})</span>
                </div>
                <button type="button" @click.stop="removeFile(idx)" class="shrink-0 rounded p-0.5 text-slate-400 transition hover:text-red-500" title="Hapus berkas">
                    <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                </button>
            </div>

            <div v-for="(u, uIdx) in uploading" :key="u.id" class="rounded-lg border border-slate-200 bg-slate-100/80 px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-800">
                <div class="flex items-center justify-between gap-2">
                    <div class="min-w-0">
                        <p class="truncate font-medium text-slate-800 dark:text-slate-200">{{ u.name }}</p>
                        <p class="text-[11px] text-slate-400">{{ formatBytes(u.size) }} · {{ u.status === 'done' ? 'Selesai diupload' : u.status === 'error' ? (u.error || 'Gagal') : `Mengupload ${u.progress}%` }}</p>
                    </div>
                    <button type="button" @click.stop="removeUpload(u.id)" class="shrink-0 rounded p-0.5 text-slate-400 transition hover:text-red-500" title="Hapus">
                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" /></svg>
                    </button>
                </div>
                <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700">
                    <div class="h-full rounded-full transition-all" :class="u.status === 'error' ? 'bg-red-500' : u.status === 'done' ? 'bg-emerald-500' : 'bg-primary'" :style="{ width: `${u.progress}%` }"></div>
                </div>
                <template v-if="u.status === 'done' && u.result">
                    <input type="hidden" :name="`uploaded_attachments[${uIdx}][file_name]`" :value="u.result.file_name" />
                    <input type="hidden" :name="`uploaded_attachments[${uIdx}][file_path]`" :value="u.result.file_path" />
                    <input type="hidden" :name="`uploaded_attachments[${uIdx}][file_size]`" :value="u.result.file_size" />
                    <input type="hidden" :name="`uploaded_attachments[${uIdx}][mime_type]`" :value="u.result.mime_type" />
                </template>
            </div>
        </div>
    </div>
</template>
