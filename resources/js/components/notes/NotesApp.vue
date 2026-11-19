<script setup>
import { computed, onMounted, reactive, ref } from 'vue';

const props = defineProps({
    config: {
        type: Object,
        required: true,
    },
});

const cfg = props.config;

// State
const notes = ref(cfg.initialNotes || []);
const tags = ref(cfg.initialTags || []);
const counts = ref(cfg.counts || { mine: 0, team: 0, pinned: 0, archived: 0 });

const activeScope = ref('mine'); // 'mine', 'team', 'all', 'pinned', 'archived'
const selectedTag = ref('');
const searchQuery = ref('');
const loading = ref(false);
const submitting = ref(false);
const viewMode = ref(typeof window !== 'undefined' ? localStorage.getItem('notes_view_mode') || 'list' : 'list');

function setViewMode(mode) {
    viewMode.value = mode;
    try {
        localStorage.setItem('notes_view_mode', mode);
    } catch { }
}

// Composer state
const composer = reactive({
    content: '',
    visibility: 'private',
    is_pinned: false,
    files: [],
});

const fileInput = ref(null);
const composerTextarea = ref(null);

// Edit modal state
const editModal = reactive({
    open: false,
    id: null,
    content: '',
    visibility: 'private',
    attachments: [],
    submitting: false,
});
const editTextarea = ref(null);

// Lightbox state
const lightbox = reactive({
    open: false,
    url: '',
    name: '',
});

// Helper for formatted Markdown tags
function formatContent(html) {
    if (!html) return '';
    // Highlight #tag if not inside an HTML tag
    return html.replace(/(^|\s)#([\p{L}\p{N}_-]+)/gu, '$1<span class="inline-block px-1.5 py-0.5 rounded text-xs font-medium bg-blue-50 text-primary dark:bg-primary/20 dark:text-blue-300">#$2</span>');
}

// Fetch notes based on current filters
async function fetchNotes() {
    loading.value = true;
    try {
        const params = new URLSearchParams();

        if (activeScope.value === 'pinned') {
            params.set('scope', 'mine');
            params.set('pinned', '1');
        } else if (activeScope.value === 'archived') {
            params.set('scope', 'mine');
            params.set('archived', '1');
        } else {
            params.set('scope', activeScope.value);
        }

        if (selectedTag.value) {
            params.set('tag', selectedTag.value);
        }

        if (searchQuery.value.trim()) {
            params.set('q', searchQuery.value.trim());
        }

        const res = await fetch(`${cfg.notesUrl}?${params.toString()}`, {
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });

        if (res.ok) {
            const data = await res.json();
            notes.value = data.notes;
            tags.value = data.tags;
            counts.value = data.counts;
        }
    } catch (e) {
        window.showToast?.('Gagal memuat catatan.', 'error');
    } finally {
        loading.value = false;
    }
}

function setScope(scope) {
    activeScope.value = scope;
    fetchNotes();
}

function toggleTag(tagName) {
    if (selectedTag.value === tagName) {
        selectedTag.value = '';
    } else {
        selectedTag.value = tagName;
    }
    fetchNotes();
}

function clearFilters() {
    selectedTag.value = '';
    searchQuery.value = '';
    activeScope.value = 'mine';
    fetchNotes();
}

let searchTimer = null;
function onSearch() {
    clearTimeout(searchTimer);
    searchTimer = setTimeout(() => {
        fetchNotes();
    }, 350);
}

// Composer formatting helpers
function insertText(prefix, suffix = '') {
    const textarea = composerTextarea.value;
    if (!textarea) return;

    const start = textarea.selectionStart;
    const end = textarea.selectionEnd;
    const text = composer.content;
    const selected = text.substring(start, end);

    composer.content = text.substring(0, start) + prefix + selected + suffix + text.substring(end);

    setTimeout(() => {
        textarea.focus();
        textarea.setSelectionRange(start + prefix.length, end + prefix.length);
    }, 0);
}

function onFileSelect(event) {
    const selected = Array.from(event.target.files || []);
    composer.files.push(...selected);
    event.target.value = '';
}

function removeComposerFile(index) {
    composer.files.splice(index, 1);
}

function isImageFile(file) {
    return file.type && file.type.startsWith('image/');
}

function getFilePreview(file) {
    return URL.createObjectURL(file);
}

// Create Note
async function createNote() {
    if (!composer.content.trim()) {
        window.showToast?.('Konten catatan tidak boleh kosong.', 'error');
        return;
    }

    submitting.value = true;
    try {
        const formData = new FormData();
        formData.append('content', composer.content);
        formData.append('visibility', composer.visibility);
        formData.append('is_pinned', composer.is_pinned ? '1' : '0');

        for (let i = 0; i < composer.files.length; i++) {
            formData.append('attachments[]', composer.files[i]);
        }

        const res = await fetch(cfg.notesStore, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': cfg.csrf,
            },
            body: formData,
        });

        if (!res.ok) {
            const err = await res.json().catch(() => ({}));
            window.showToast?.(err.message || 'Gagal menyimpan catatan.', 'error');
            return;
        }

        const data = await res.json();
        composer.content = '';
        composer.is_pinned = false;
        composer.files = [];

        window.showToast?.('Catatan berhasil disimpan.');
        fetchNotes();
    } catch (e) {
        window.showToast?.('Gagal menyimpan catatan. Periksa koneksi.', 'error');
    } finally {
        submitting.value = false;
    }
}

// Toggle Pin
async function togglePin(note) {
    try {
        const res = await fetch(`${cfg.notesUrl}/${note.id}/pin`, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': cfg.csrf,
            },
        });

        if (res.ok) {
            note.is_pinned = !note.is_pinned;
            window.showToast?.(note.is_pinned ? 'Catatan disematkan di atas.' : 'Sematkan catatan dilepas.');
            fetchNotes();
        }
    } catch (e) {
        window.showToast?.('Gagal mengubah pin catatan.', 'error');
    }
}

// Toggle Archive
async function toggleArchive(note) {
    try {
        const res = await fetch(`${cfg.notesUrl}/${note.id}/archive`, {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': cfg.csrf,
            },
        });

        if (res.ok) {
            const data = await res.json();
            note.is_archived = data.is_archived;
            window.showToast?.(data.is_archived ? 'Catatan diarsipkan.' : 'Catatan dipulihkan dari arsip.');
            fetchNotes();
        }
    } catch (e) {
        window.showToast?.('Gagal mengubah arsip catatan.', 'error');
    }
}

// Delete Note
async function deleteNote(note) {
    if (!window.confirm('Hapus catatan ini beserta semua lampirannya?')) {
        return;
    }

    try {
        const res = await fetch(`${cfg.notesUrl}/${note.id}`, {
            method: 'DELETE',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': cfg.csrf,
            },
        });

        if (res.ok) {
            window.showToast?.('Catatan dihapus.');
            fetchNotes();
        } else {
            window.showToast?.('Gagal menghapus catatan.', 'error');
        }
    } catch (e) {
        window.showToast?.('Gagal menghapus catatan.', 'error');
    }
}

// Edit Modal
function openEditModal(note) {
    editModal.id = note.id;
    editModal.content = note.content;
    editModal.visibility = note.visibility.value;
    editModal.attachments = [...(note.attachments || [])];
    editModal.open = true;
    setTimeout(() => {
        editTextarea.value?.focus();
    }, 50);
}

function insertEditText(prefix, suffix = '') {
    const textarea = editTextarea.value;
    if (!textarea) return;

    const start = textarea.selectionStart;
    const end = textarea.selectionEnd;
    const text = editModal.content;
    const selected = text.substring(start, end);

    editModal.content = text.substring(0, start) + prefix + selected + suffix + text.substring(end);

    setTimeout(() => {
        textarea.focus();
        textarea.setSelectionRange(start + prefix.length, end + prefix.length);
    }, 0);
}

async function deleteModalAttachment(attId) {
    if (!window.confirm('Hapus lampiran ini?')) return;
    try {
        const res = await fetch(`${cfg.notesUrl}/${editModal.id}/attachments/${attId}`, {
            method: 'DELETE',
            headers: {
                Accept: 'application/json',
                'X-CSRF-TOKEN': cfg.csrf,
            },
        });
        if (res.ok) {
            editModal.attachments = editModal.attachments.filter(a => a.id !== attId);
            window.showToast?.('Lampiran dihapus.');
            fetchNotes();
        }
    } catch (e) {
        window.showToast?.('Gagal menghapus lampiran.', 'error');
    }
}

async function saveEdit() {
    if (!editModal.content.trim()) {
        window.showToast?.('Konten catatan tidak boleh kosong.', 'error');
        return;
    }

    editModal.submitting = true;
    try {
        const res = await fetch(`${cfg.notesUrl}/${editModal.id}`, {
            method: 'PUT',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': cfg.csrf,
            },
            body: JSON.stringify({
                content: editModal.content,
                visibility: editModal.visibility,
            }),
        });

        if (res.ok) {
            editModal.open = false;
            window.showToast?.('Catatan diperbarui.');
            fetchNotes();
        } else {
            const err = await res.json().catch(() => ({}));
            window.showToast?.(err.message || 'Gagal memperbarui catatan.', 'error');
        }
    } catch (e) {
        window.showToast?.('Gagal memperbarui catatan.', 'error');
    } finally {
        editModal.submitting = false;
    }
}

function openLightbox(url, name) {
    lightbox.url = url;
    lightbox.name = name;
    lightbox.open = true;
}
</script>

<template>
    <div class="space-y-6">
        <!-- Header -->
        <div class="flex flex-col gap-2 sm:flex-row sm:items-center sm:justify-between">
            <div>
                <h1 class="text-2xl font-bold text-dark dark:text-white">Catatan</h1>
                <p class="text-sm text-slate-500 dark:text-slate-400">Micro-note & timeline pemikiran pribadi ala Memos
                </p>
            </div>
            <div class="flex items-center gap-2 text-xs text-slate-500 dark:text-slate-400">
                <span
                    class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 px-2.5 py-1 font-medium text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                    <svg class="h-3.5 w-3.5 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                    </svg>
                    {{ counts.mine }} Catatan Saya
                </span>
                <span
                    class="inline-flex items-center gap-1.5 rounded-full bg-blue-50 px-2.5 py-1 font-medium text-primary dark:bg-primary/20 dark:text-blue-300">
                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                    </svg>
                    {{ counts.team }} Berbagi Tim
                </span>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-4">
            <!-- Sidebar Navigation -->
            <aside class="space-y-4 lg:col-span-1">
                <!-- Navigation Menu -->
                <div class="rounded-xl border border-slate-200 bg-white p-3 dark:border-slate-700 dark:bg-slate-900">
                    <div class="space-y-1">
                        <button type="button"
                            class="flex w-full items-center justify-between rounded-lg px-3 py-2 text-sm font-medium transition"
                            :class="activeScope === 'mine' ? 'bg-primary/10 text-primary font-semibold' : 'text-slate-600 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800'"
                            @click="setScope('mine')">
                            <span class="flex items-center gap-2">
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                                </svg>
                                Catatan Saya
                            </span>
                            <span
                                class="rounded-full px-2 py-0.5 text-xs bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300">{{
                                    counts.mine }}</span>
                        </button>

                        <button type="button"
                            class="flex w-full items-center justify-between rounded-lg px-3 py-2 text-sm font-medium transition"
                            :class="activeScope === 'team' ? 'bg-primary/10 text-primary font-semibold' : 'text-slate-600 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800'"
                            @click="setScope('team')">
                            <span class="flex items-center gap-2">
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                                </svg>
                                Berbagi Tim
                            </span>
                            <span
                                class="rounded-full px-2 py-0.5 text-xs bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300">{{
                                    counts.team }}</span>
                        </button>

                        <button type="button"
                            class="flex w-full items-center justify-between rounded-lg px-3 py-2 text-sm font-medium transition"
                            :class="activeScope === 'pinned' ? 'bg-primary/10 text-primary font-semibold' : 'text-slate-600 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800'"
                            @click="setScope('pinned')">
                            <span class="flex items-center gap-2">
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M5 5a2 2 0 012-2h10a2 2 0 012 2v16l-7-3.5L5 21V5z" />
                                </svg>
                                Disematkan
                            </span>
                            <span
                                class="rounded-full px-2 py-0.5 text-xs bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300">{{
                                    counts.pinned }}</span>
                        </button>

                        <button type="button"
                            class="flex w-full items-center justify-between rounded-lg px-3 py-2 text-sm font-medium transition"
                            :class="activeScope === 'archived' ? 'bg-primary/10 text-primary font-semibold' : 'text-slate-600 hover:bg-slate-50 dark:text-slate-300 dark:hover:bg-slate-800'"
                            @click="setScope('archived')">
                            <span class="flex items-center gap-2">
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4" />
                                </svg>
                                Arsip
                            </span>
                            <span
                                class="rounded-full px-2 py-0.5 text-xs bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300">{{
                                    counts.archived }}</span>
                        </button>
                    </div>

                    <div class="mt-4 border-t border-slate-100 pt-3 dark:border-slate-800">
                        <div class="relative">
                            <input v-model="searchQuery" type="search" placeholder="Cari isi catatan…"
                                class="w-full rounded-lg border border-slate-200 px-3 py-1.5 text-xs text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                                @input="onSearch" />
                        </div>
                    </div>
                </div>

                <!-- Tags Widget -->
                <div class="rounded-xl border border-slate-200 bg-white p-3 dark:border-slate-700 dark:bg-slate-900">
                    <div class="flex items-center justify-between mb-2">
                        <span
                            class="text-xs font-semibold uppercase tracking-wider text-slate-400 dark:text-slate-500">Tagar
                            (#tag)</span>
                        <button v-if="selectedTag" type="button" class="text-xs text-primary hover:underline"
                            @click="selectedTag = ''; fetchNotes()">
                            Reset
                        </button>
                    </div>

                    <div v-if="tags.length" class="flex flex-wrap gap-1.5">
                        <button v-for="t in tags" :key="t.name" type="button"
                            class="inline-flex items-center gap-1 rounded-md px-2 py-1 text-xs transition"
                            :class="selectedTag === t.name
                                ? 'bg-primary text-white font-semibold'
                                : 'bg-slate-100 text-slate-600 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-300 dark:hover:bg-slate-700'" @click="toggleTag(t.name)">
                            <span>#{{ t.name }}</span>
                            <span class="text-[10px] opacity-75">({{ t.count }})</span>
                        </button>
                    </div>
                    <p v-else class="text-xs text-slate-400 dark:text-slate-500 py-2">
                        Belum ada tag. Tulis #tag pada catatanmu!
                    </p>
                </div>
            </aside>

            <!-- Main Stream Timeline -->
            <main class="space-y-4 lg:col-span-3">
                <!-- Composer Card -->
                <div
                    class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900">
                    <textarea ref="composerTextarea" v-model="composer.content" rows="3"
                        placeholder="Apa yang kamu pikirkan? (Gunakan #tag untuk mengkategorikan)"
                        class="w-full resize-none border-0 bg-transparent p-0 text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-0 dark:text-slate-100 dark:placeholder-slate-500"></textarea>

                    <!-- Pending file previews -->
                    <div v-if="composer.files.length" class="mt-2 flex flex-wrap gap-2">
                        <div v-for="(file, idx) in composer.files" :key="idx"
                            class="relative flex items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 p-1.5 pr-2 text-xs dark:border-slate-700 dark:bg-slate-800">
                            <img v-if="isImageFile(file)" :src="getFilePreview(file)"
                                class="h-8 w-8 rounded object-cover" />
                            <svg v-else class="h-6 w-6 text-slate-400" fill="none" stroke="currentColor"
                                viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            <span class="max-w-[120px] truncate text-slate-700 dark:text-slate-200">{{ file.name
                            }}</span>
                            <button type="button" class="ml-1 text-slate-400 hover:text-red-500"
                                @click="removeComposerFile(idx)">&times;</button>
                        </div>
                    </div>

                    <!-- Composer Toolbar & Actions -->
                    <div
                        class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-slate-100 pt-3 dark:border-slate-800">
                        <!-- Markdown quick tags -->
                        <div class="flex items-center gap-1 text-slate-400">
                            <button type="button" title="Tag"
                                class="rounded p-1.5 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200 text-xs font-bold"
                                @click="insertText('#')">#</button>
                            <button type="button" title="Tebal"
                                class="rounded p-1.5 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200 font-bold text-xs"
                                @click="insertText('**', '**')">B</button>
                            <button type="button" title="Miring"
                                class="rounded p-1.5 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200 italic text-xs"
                                @click="insertText('*', '*')">I</button>
                            <button type="button" title="Daftar Checklist"
                                class="rounded p-1.5 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200"
                                @click="insertText('- [ ] ')">
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                                </svg>
                            </button>
                            <button type="button" title="Daftar Bullet"
                                class="rounded p-1.5 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200"
                                @click="insertText('- ')">
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M4 6h16M4 12h16M4 18h16" />
                                </svg>
                            </button>
                            <button type="button" title="Kode"
                                class="rounded p-1.5 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200"
                                @click="insertText('`', '`')">
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4" />
                                </svg>
                            </button>
                            <button type="button" title="Lampirkan File / Gambar"
                                class="rounded p-1.5 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200"
                                @click="fileInput?.click()">
                                <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13" />
                                </svg>
                            </button>
                            <input ref="fileInput" type="file" multiple class="hidden" @change="onFileSelect" />
                        </div>

                        <!-- Right controls -->
                        <div class="flex items-center gap-2">
                            <label class="flex items-center gap-1.5 text-xs text-slate-500 cursor-pointer select-none">
                                <input v-model="composer.is_pinned" type="checkbox"
                                    class="rounded border-slate-300 text-primary focus:ring-primary dark:border-slate-700 dark:bg-slate-800" />
                                <span>Sematkan</span>
                            </label>

                            <div class="relative flex items-center">
                                <svg v-if="composer.visibility === 'private'"
                                    class="pointer-events-none absolute left-2 h-3.5 w-3.5 text-slate-400" fill="none"
                                    stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                                </svg>
                                <svg v-else class="pointer-events-none absolute left-2 h-3.5 w-3.5 text-slate-400"
                                    fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                        d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                                </svg>
                                <select v-model="composer.visibility"
                                    class="rounded-lg border border-slate-200 bg-slate-50 pl-7 pr-6 py-1 text-xs text-slate-700 focus:outline-none dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200">
                                    <option value="private">Pribadi</option>
                                    <option value="team">Tim</option>
                                </select>
                            </div>

                            <button type="button" :disabled="submitting || !composer.content.trim()"
                                class="rounded-lg bg-primary px-3.5 py-1.5 text-xs font-semibold text-white shadow-sm hover:bg-blue-700 disabled:opacity-50"
                                @click="createNote">
                                {{ submitting ? 'Menyimpan…' : 'Kirim' }}
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Active Filter Banner -->
                <div v-if="selectedTag || searchQuery || activeScope !== 'mine'"
                    class="flex items-center justify-between rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs text-slate-600 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300">
                    <div class="flex items-center gap-2">
                        <span class="font-medium text-slate-400">Filter aktif:</span>
                        <span v-if="selectedTag"
                            class="rounded bg-blue-50 px-1.5 py-0.5 font-semibold text-primary dark:bg-primary/20">
                            #{{ selectedTag }}
                        </span>
                        <span v-if="searchQuery" class="rounded bg-slate-100 px-1.5 py-0.5 dark:bg-slate-800">
                            "{{ searchQuery }}"
                        </span>
                        <span v-if="activeScope !== 'mine'"
                            class="rounded bg-slate-100 px-1.5 py-0.5 capitalize dark:bg-slate-800">
                            {{ activeScope }}
                        </span>
                    </div>
                    <button type="button" class="text-primary hover:underline" @click="clearFilters">
                        Hapus Filter
                    </button>
                </div>

                <!-- View Mode & Count Bar -->
                <div class="flex items-center justify-between">
                    <span class="text-xs font-semibold uppercase tracking-wider text-slate-400 dark:text-slate-500">
                        {{ notes.length }} Catatan
                    </span>
                    <div
                        class="flex items-center rounded-lg border border-slate-200 bg-white p-0.5 shadow-sm dark:border-slate-700 dark:bg-slate-900">
                        <button type="button" class="rounded p-1 text-xs transition"
                            :class="viewMode === 'list' ? 'bg-slate-100 text-primary dark:bg-slate-800' : 'text-slate-400 hover:text-slate-600 dark:hover:text-slate-200'"
                            title="Tampilan List" @click="setViewMode('list')">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M4 6h16M4 12h16M4 18h16" />
                            </svg>
                        </button>
                        <button type="button" class="rounded p-1 text-xs transition"
                            :class="viewMode === 'grid' ? 'bg-slate-100 text-primary dark:bg-slate-800' : 'text-slate-400 hover:text-slate-600 dark:hover:text-slate-200'"
                            title="Tampilan Grid" @click="setViewMode('grid')">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z" />
                            </svg>
                        </button>
                    </div>
                </div>

                <!-- Memo Feed Cards -->
                <div v-if="loading" class="space-y-3 py-6 text-center text-sm text-slate-400">
                    Memuat catatan…
                </div>

                <div v-else-if="!notes.length"
                    class="rounded-xl border border-dashed border-slate-300 bg-white p-8 text-center text-sm text-slate-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-400">
                    Tidak ada catatan yang ditemukan.
                </div>

                <div v-else
                    :class="viewMode === 'grid' ? 'grid grid-cols-1 md:grid-cols-2 gap-3 items-start' : 'space-y-3'">
                    <div v-for="note in notes" :key="note.id"
                        class="relative rounded-xl border border-slate-200 bg-white p-4 shadow-sm transition hover:border-slate-300 dark:border-slate-700 dark:bg-slate-900 dark:hover:border-slate-600">
                        <!-- Pinned badge -->
                        <div v-if="note.is_pinned"
                            class="absolute -top-2.5 right-4 flex items-center gap-1 rounded-full bg-amber-500 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider text-white shadow-sm">
                            <svg class="h-3 w-3" fill="currentColor" viewBox="0 0 20 20">
                                <path d="M5 4a2 2 0 012-2h6a2 2 0 012 2v14l-5-2.5L5 18V4z" />
                            </svg>
                            Disematkan
                        </div>

                        <!-- Card Header -->
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <span
                                    class="flex h-7 w-7 items-center justify-center rounded-full bg-primary/10 text-xs font-bold text-primary dark:bg-primary/20">
                                    {{ (note.user?.name || 'U').charAt(0).toUpperCase() }}
                                </span>
                                <span class="text-sm font-semibold text-slate-700 dark:text-slate-200">
                                    {{ note.user?.name || 'User' }}
                                </span>
                                <span class="text-slate-300 dark:text-slate-600">&middot;</span>
                                <span class="text-xs text-slate-400 dark:text-slate-500" :title="note.created_at">
                                    {{ note.created_at_label }}
                                </span>
                            </div>

                            <div class="flex items-center gap-2">
                                <span
                                    class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-semibold"
                                    :class="note.visibility.badge_class">
                                    <svg v-if="note.visibility.value === 'private'" class="h-3 w-3" fill="none"
                                        stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                                    </svg>
                                    <svg v-else class="h-3 w-3" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                                    </svg>
                                    {{ note.visibility.label }}
                                </span>

                                <!-- Action buttons for owner -->
                                <div v-if="note.is_owner" class="flex items-center gap-1">
                                    <button type="button"
                                        class="rounded p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600 dark:hover:bg-slate-800 dark:hover:text-slate-300"
                                        :title="note.is_pinned ? 'Lepas Pin' : 'Sematkan ke atas'"
                                        @click="togglePin(note)">
                                        <svg class="h-4 w-4"
                                            :class="note.is_pinned ? 'text-amber-500 fill-amber-500' : ''" fill="none"
                                            stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M5 5a2 2 0 012-2h10a2 2 0 012 2v16l-7-3.5L5 21V5z" />
                                        </svg>
                                    </button>

                                    <button type="button"
                                        class="rounded p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600 dark:hover:bg-slate-800 dark:hover:text-slate-300"
                                        title="Ubah catatan" @click="openEditModal(note)">
                                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z" />
                                        </svg>
                                    </button>

                                    <button type="button"
                                        class="rounded p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600 dark:hover:bg-slate-800 dark:hover:text-slate-300"
                                        :title="note.is_archived ? 'Pulihkan dari arsip' : 'Arsipkan'"
                                        @click="toggleArchive(note)">
                                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4" />
                                        </svg>
                                    </button>

                                    <button type="button"
                                        class="rounded p-1 text-slate-400 hover:bg-red-50 hover:text-red-500 dark:hover:bg-red-950/50"
                                        title="Hapus catatan" @click="deleteNote(note)">
                                        <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                        </svg>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Card Content (Markdown) -->
                        <div class="prose prose-sm dark:prose-invert max-w-none mt-3 text-slate-700 dark:text-slate-300 leading-relaxed break-words"
                            v-html="formatContent(note.rendered_html)"></div>

                        <!-- Attachments Gallery -->
                        <div v-if="note.attachments && note.attachments.length"
                            class="mt-3 space-y-2 border-t border-slate-100 pt-3 dark:border-slate-800">
                            <!-- Image thumbnails -->
                            <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 md:grid-cols-4">
                                <template v-for="att in note.attachments" :key="att.id">
                                    <div v-if="att.is_image"
                                        class="group relative h-28 cursor-pointer overflow-hidden rounded-lg border border-slate-200 bg-slate-100 dark:border-slate-700 dark:bg-slate-800"
                                        @click="openLightbox(att.url, att.file_name)">
                                        <img :src="att.url" :alt="att.file_name"
                                            class="h-full w-full object-cover transition duration-150 group-hover:scale-105" />
                                    </div>
                                </template>
                            </div>

                            <!-- Non-image file chips -->
                            <div class="flex flex-wrap gap-2">
                                <template v-for="att in note.attachments" :key="att.id">
                                    <a v-if="!att.is_image" :href="att.url" target="_blank" download
                                        class="flex items-center gap-2 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1.5 text-xs text-slate-600 hover:bg-slate-100 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300 dark:hover:bg-slate-700">
                                        <svg class="h-4 w-4 text-slate-400" fill="none" stroke="currentColor"
                                            viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                                d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                        </svg>
                                        <span class="max-w-[160px] truncate">{{ att.file_name }}</span>
                                        <span class="text-[10px] text-slate-400">({{ att.human_size }})</span>
                                    </a>
                                </template>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>

        <!-- Edit Modal -->
        <div v-if="editModal.open"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-sm"
            @click.self="editModal.open = false">
            <div
                class="w-full max-w-4xl rounded-xl border border-slate-200 bg-white p-5 shadow-2xl dark:border-slate-700 dark:bg-slate-900">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-slate-800">
                    <h3 class="text-base font-bold text-dark dark:text-white">Ubah Catatan</h3>
                    <button type="button" class="text-slate-400 hover:text-slate-600 dark:hover:text-slate-200"
                        @click="editModal.open = false">
                        <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                <div class="mt-4 space-y-3">
                    <!-- Format toolbar inside modal -->
                    <div
                        class="flex items-center gap-1 border-b border-slate-100 pb-2 text-slate-400 dark:border-slate-800">
                        <button type="button" title="Tag"
                            class="rounded p-1.5 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200 text-xs font-bold"
                            @click="insertEditText('#')">#</button>
                        <button type="button" title="Tebal"
                            class="rounded p-1.5 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200 font-bold text-xs"
                            @click="insertEditText('**', '**')">B</button>
                        <button type="button" title="Miring"
                            class="rounded p-1.5 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200 italic text-xs"
                            @click="insertEditText('*', '*')">I</button>
                        <button type="button" title="Daftar Checklist"
                            class="rounded p-1.5 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200"
                            @click="insertEditText('- [ ] ')">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                            </svg>
                        </button>
                        <button type="button" title="Daftar Bullet"
                            class="rounded p-1.5 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200"
                            @click="insertEditText('- ')">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M4 6h16M4 12h16M4 18h16" />
                            </svg>
                        </button>
                        <button type="button" title="Kode"
                            class="rounded p-1.5 hover:bg-slate-100 hover:text-slate-700 dark:hover:bg-slate-800 dark:hover:text-slate-200"
                            @click="insertEditText('`', '`')">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4" />
                            </svg>
                        </button>
                    </div>

                    <textarea ref="editTextarea" v-model="editModal.content" rows="16"
                        class="w-full rounded-lg border border-slate-200 p-3 text-sm text-slate-800 focus:border-primary focus:outline-none dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100"></textarea>

                    <!-- Existing Attachments in modal -->
                    <div v-if="editModal.attachments && editModal.attachments.length" class="space-y-1">
                        <span class="text-xs font-medium text-slate-400">Lampiran saat ini:</span>
                        <div class="flex flex-wrap gap-2">
                            <div v-for="att in editModal.attachments" :key="att.id"
                                class="flex items-center gap-1.5 rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs dark:border-slate-700 dark:bg-slate-800">
                                <span class="max-w-[150px] truncate text-slate-700 dark:text-slate-200">{{ att.file_name
                                }}</span>
                                <button type="button" class="text-slate-400 hover:text-red-500" title="Hapus lampiran"
                                    @click="deleteModalAttachment(att.id)">
                                    <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                            d="M6 18L18 6M6 6l12 12" />
                                    </svg>
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center justify-between pt-2">
                        <div class="relative flex items-center">
                            <svg v-if="editModal.visibility === 'private'"
                                class="pointer-events-none absolute left-2.5 h-3.5 w-3.5 text-slate-400" fill="none"
                                stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z" />
                            </svg>
                            <svg v-else class="pointer-events-none absolute left-2.5 h-3.5 w-3.5 text-slate-400"
                                fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                    d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                            </svg>
                            <select v-model="editModal.visibility"
                                class="rounded-lg border border-slate-200 pl-8 pr-3 py-1.5 text-xs text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200">
                                <option value="private">Pribadi</option>
                                <option value="team">Tim</option>
                            </select>
                        </div>

                        <div class="flex items-center gap-2">
                            <button type="button"
                                class="rounded-lg border border-slate-200 px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"
                                @click="editModal.open = false">
                                Batal
                            </button>
                            <button type="button" :disabled="editModal.submitting || !editModal.content.trim()"
                                class="rounded-lg bg-primary px-4 py-1.5 text-xs font-semibold text-white hover:bg-blue-700 disabled:opacity-50"
                                @click="saveEdit">
                                {{ editModal.submitting ? 'Menyimpan…' : 'Simpan Perubahan' }}
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Lightbox Modal -->
        <div v-if="lightbox.open" class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4"
            @click.self="lightbox.open = false">
            <div class="relative max-h-[90vh] max-w-4xl">
                <button type="button"
                    class="absolute -top-10 right-0 rounded-full bg-white/20 p-1.5 text-white hover:bg-white/40 focus:outline-none"
                    @click="lightbox.open = false">
                    <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                            d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
                <img :src="lightbox.url" :alt="lightbox.name"
                    class="max-h-[85vh] rounded-lg object-contain shadow-2xl" />
            </div>
        </div>
    </div>
</template>
