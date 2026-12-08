<script setup>
import { onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import { Editor, EditorContent } from '@tiptap/vue-3';
import StarterKit from '@tiptap/starter-kit';
import Placeholder from '@tiptap/extension-placeholder';
import FileDropzone from './FileDropzone.vue';
import AttachmentPreviewModal from './AttachmentPreviewModal.vue';
import { isPreviewableImage } from './utils';

const preview = ref(null);
const dropzoneRef = ref(null);
const editor = ref(null);
const comments = ref([]);
const activities = ref([]);
const commentBody = ref('');
const commentLoading = ref(false);
const commentSubmitting = ref(false);

const props = defineProps({
    show: { type: Boolean, default: false },
    task: { type: Object, default: null },
    taskGroups: { type: Array, required: true },
    users: { type: Array, default: () => [] },
    labels: { type: Array, default: () => [] },
    project: { type: Object, required: true },
    cfg: { type: Object, required: true },
});

defineEmits(['close']);

const form = reactive({
    id: null,
    task_group_id: '',
    priority: 'medium',
    title: '',
    description: '',
    estimation: '',
    fixed_price: '',
    due_date: '',
    assigned_to_user_id: '',
    label_ids: [],
    billable: false,
    attachments: [],
});

function normalizeDescription(desc) {
    const value = desc || '';
    if (!value) return '';
    return value.trim().startsWith('<')
        ? value
        : `<p>${value.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/\n/g, '<br>')}</p>`;
}

async function loadTaskMeta(taskId) {
    if (!taskId) return;
    commentLoading.value = true;
    try {
        const res = await fetch(`${props.cfg.urls.tasksBase}/${taskId}/comments`, {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        });
        if (!res.ok) return;
        const data = await res.json();
        comments.value = data.comments || [];
        activities.value = data.activities || [];
    } finally {
        commentLoading.value = false;
    }
}

async function submitComment() {
    const body = commentBody.value.trim();
    if (!body || !form.id || commentSubmitting.value) return;
    commentSubmitting.value = true;
    try {
        const res = await fetch(`${props.cfg.urls.tasksBase}/${form.id}/comments`, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': props.cfg.csrf,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({ body }),
        });
        if (!res.ok) return;
        const data = await res.json();
        comments.value = data.comments || [];
        activities.value = data.activities || [];
        commentBody.value = '';
    } finally {
        commentSubmitting.value = false;
    }
}

async function deleteComment(commentId) {
    if (!form.id || !confirm('Hapus komentar ini?')) return;
    const res = await fetch(`${props.cfg.urls.tasksBase}/${form.id}/comments/${commentId}`, {
        method: 'DELETE',
        headers: {
            'Accept': 'application/json',
            'X-CSRF-TOKEN': props.cfg.csrf,
            'X-Requested-With': 'XMLHttpRequest',
        },
    });
    if (!res.ok) return;
    const data = await res.json();
    comments.value = data.comments || [];
    activities.value = data.activities || [];
}

function activityLabel(action) {
    const map = {
        created: 'membuat task',
        updated: 'memperbarui task',
        moved: 'memindahkan task',
        comment_added: 'menambah komentar',
        comment_deleted: 'menghapus komentar',
    };
    return map[action] || action;
}

function syncEditor(task) {
    if (!editor.value || !task) return;
    form.id = task.id;
    form.task_group_id = task.task_group_id;
    form.priority = typeof task.priority === 'object' && task.priority !== null ? task.priority.value : (task.priority || 'medium');
    form.title = task.title || '';
    form.description = task.description || '';
    form.estimation = task.estimation || '';
    form.fixed_price = task.fixed_price ? Math.round(Number(task.fixed_price)) : '';
    form.due_date = task.due_date || '';
    form.assigned_to_user_id = task.assigned_to_user_id || '';
    form.billable = Boolean(task.billable);
    form.label_ids = (task.labels || []).map(l => l.id);
    form.attachments = task.attachments || [];
    editor.value.commands.setContent(normalizeDescription(task.description), false);
    loadTaskMeta(task.id);
}

onMounted(() => {
    editor.value = new Editor({
        extensions: [
            StarterKit.configure({
                link: { openOnClick: false },
            }),
            Placeholder.configure({ placeholder: 'Tulis deskripsi task...' }),
        ],
        content: normalizeDescription(props.task?.description),
        onUpdate: ({ editor: ed }) => {
            form.description = ed.isEmpty ? '' : ed.getHTML();
        },
    });

    if (props.task) {
        syncEditor(props.task);
    }
});

watch(() => props.task, (task) => {
    if (!task) return;
    if (!editor.value) return;
    syncEditor(task);
}, { immediate: true });

onBeforeUnmount(() => {
    editor.value?.destroy();
    editor.value = null;
});

function isImage(att) {
    return isPreviewableImage(att);
}

function fileIcon(mime) {
    const m = (mime || '').toLowerCase();
    if (m.includes('pdf')) return 'PDF';
    if (m.includes('video')) return 'VID';
    if (m.includes('audio')) return 'AUD';
    if (m.includes('zip') || m.includes('rar') || m.includes('compressed')) return 'ZIP';
    if (m.includes('word') || m.includes('document')) return 'DOC';
    if (m.includes('sheet') || m.includes('excel')) return 'XLS';
    if (m.includes('presentation') || m.includes('powerpoint')) return 'PPT';
    if (m.includes('text')) return 'TXT';
    return 'FILE';
}

function iconClass(mime) {
    const m = (mime || '').toLowerCase();
    if (m.includes('pdf')) return 'bg-red-100 text-red-700 dark:bg-red-500/10 dark:text-red-300';
    if (m.includes('video')) return 'bg-purple-100 text-purple-700 dark:bg-purple-500/10 dark:text-purple-300';
    if (m.includes('audio')) return 'bg-amber-100 text-amber-700 dark:bg-amber-500/10 dark:text-amber-300';
    if (m.includes('zip') || m.includes('rar') || m.includes('compressed')) return 'bg-slate-200 text-slate-700 dark:bg-slate-700 dark:text-slate-200';
    if (m.includes('word') || m.includes('document')) return 'bg-blue-100 text-blue-700 dark:bg-blue-500/10 dark:text-blue-300';
    if (m.includes('sheet') || m.includes('excel')) return 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300';
    return 'bg-slate-100 text-slate-700 dark:bg-slate-700 dark:text-slate-200';
}

function toggleMark(cmd) {
    const ed = editor.value;
    if (!ed) return;
    ed.chain().focus()[cmd]().run();
}

function setHeading(level) {
    const ed = editor.value;
    if (!ed) return;
    ed.chain().focus().toggleHeading({ level }).run();
}

function toggleList(type) {
    const ed = editor.value;
    if (!ed) return;
    if (type === 'bullet') ed.chain().focus().toggleBulletList().run();
    if (type === 'ordered') ed.chain().focus().toggleOrderedList().run();
}
</script>

<template>
    <div v-if="show && task" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4">
        <div class="flex max-h-[92vh] w-full max-w-6xl flex-col overflow-hidden rounded-xl border border-slate-200 bg-white shadow-2xl dark:border-slate-700 dark:bg-slate-900">
            <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4 dark:border-slate-800">
                <div>
                    <h3 class="text-lg font-bold text-dark dark:text-white">Detail & Edit Task</h3>
                    <p v-if="task.parent_id" class="mt-1 text-xs text-slate-500 dark:text-slate-400">
                        Subtask dari: <span class="font-semibold text-slate-700 dark:text-slate-200">{{ task.parent?.title }}</span>
                    </p>
                </div>
                <button type="button" @click="$emit('close')" class="text-2xl font-bold leading-none text-slate-400 hover:text-slate-600">&times;</button>
            </div>

            <form
                method="POST"
                :action="`${cfg.urls.tasksBase}/${form.id}`"
                enctype="multipart/form-data"
                class="overflow-y-auto px-6 py-5">
                <input type="hidden" name="_token" :value="cfg.csrf" />
                <input type="hidden" name="_method" value="PUT" />
                <input type="hidden" name="sync_labels" value="1" />
                <input type="hidden" name="description" :value="form.description" />

                <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <div class="space-y-5 lg:col-span-2">
                        <div>
                            <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">Judul Task</label>
                            <input
                                type="text"
                                name="title"
                                v-model="form.title"
                                required
                                class="mt-1 block w-full rounded-lg border border-slate-200 py-2.5 px-3 text-sm focus:border-primary focus:ring-primary dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"
                            />
                        </div>

                        <div>
                            <div class="mb-1.5 flex items-center justify-between gap-3">
                                <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">Deskripsi</label>
                                <div class="flex flex-wrap items-center gap-1">
                                    <button type="button" @click="toggleMark('toggleBold')" class="rounded border border-slate-200 px-2 py-1 text-xs text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">Bold</button>
                                    <button type="button" @click="toggleMark('toggleItalic')" class="rounded border border-slate-200 px-2 py-1 text-xs text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">Italic</button>
                                    <button type="button" @click="toggleMark('toggleUnderline')" class="rounded border border-slate-200 px-2 py-1 text-xs text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">Underline</button>
                                    <button type="button" @click="setHeading(2)" class="rounded border border-slate-200 px-2 py-1 text-xs text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">H2</button>
                                    <button type="button" @click="toggleList('bullet')" class="rounded border border-slate-200 px-2 py-1 text-xs text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">Bullet</button>
                                    <button type="button" @click="toggleList('ordered')" class="rounded border border-slate-200 px-2 py-1 text-xs text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">Number</button>
                                </div>
                            </div>
                            <div class="task-editor rounded-lg border border-slate-200 bg-white dark:border-slate-700 dark:bg-slate-800">
                                <EditorContent :editor="editor" class="min-h-[220px] px-4 py-3 text-sm text-slate-700 dark:text-slate-200" />
                            </div>
                        </div>

                        <div v-if="form.attachments && form.attachments.length">
                            <label class="mb-2 block text-sm font-medium text-slate-700 dark:text-slate-300">Lampiran Tersimpan</label>
                            <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4">
                                <div v-for="att in form.attachments" :key="att.id" class="group relative overflow-hidden rounded-xl border border-slate-200 bg-slate-50 dark:border-slate-700 dark:bg-slate-800/60">
                                    <button
                                        v-if="isImage(att)"
                                        type="button"
                                        class="block aspect-[4/3] w-full overflow-hidden bg-slate-100 dark:bg-slate-800"
                                        @click="preview = att"
                                        :title="`Pratinjau ${att.file_name}`">
                                        <img :src="att.url" :alt="att.file_name" class="h-full w-full object-cover transition duration-200 group-hover:scale-[1.02]" loading="lazy" />
                                    </button>
                                    <a
                                        v-else
                                        :href="att.url"
                                        target="_blank"
                                        download
                                        class="flex aspect-[4/3] w-full flex-col items-center justify-center gap-2 bg-slate-100 px-3 text-center dark:bg-slate-800">
                                        <span class="inline-flex h-12 w-12 items-center justify-center rounded-xl text-xs font-bold" :class="iconClass(att.mime_type)">{{ fileIcon(att.mime_type) }}</span>
                                        <span class="text-[10px] uppercase tracking-wide text-slate-400">{{ (att.mime_type || 'file').split('/').pop() }}</span>
                                    </a>

                                    <div class="space-y-1 p-2.5">
                                        <p class="truncate text-xs font-medium text-slate-700 dark:text-slate-200" :title="att.file_name">{{ att.file_name }}</p>
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="text-[10px] text-slate-400">{{ att.human_size || '' }}</span>
                                            <div class="flex items-center gap-2">
                                                <a v-if="!isImage(att)" :href="att.url" target="_blank" download class="text-[10px] font-medium text-primary hover:underline">Buka</a>
                                                <button v-else type="button" @click="preview = att" class="text-[10px] font-medium text-primary hover:underline">Lihat</button>
                                                <form method="POST" :action="`${cfg.urls.tasksBase}/${form.id}/attachments/${att.id}`" onsubmit="return confirm('Hapus lampiran ini?')">
                                                    <input type="hidden" name="_token" :value="cfg.csrf" />
                                                    <input type="hidden" name="_method" value="DELETE" />
                                                    <button type="submit" class="text-[10px] font-medium text-red-500 hover:text-red-600">Hapus</button>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <FileDropzone ref="dropzoneRef" label="Tambah Lampiran Baru (mendukung video besar, upload chunk)" name="attachments[]" :chunk-url="cfg.urls.chunkUpload" :chunk-threshold="5 * 1024 * 1024" />

                        <div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
                            <div class="rounded-xl border border-slate-200 bg-slate-50/50 p-4 dark:border-slate-700 dark:bg-slate-800/30">
                                <div class="mb-3 flex items-center justify-between">
                                    <h4 class="text-sm font-semibold text-dark dark:text-white">Komentar</h4>
                                    <span class="text-xs text-slate-400">{{ comments.length }}</span>
                                </div>

                                <div class="space-y-3">
                                    <div class="flex gap-2">
                                        <textarea v-model="commentBody" rows="2" placeholder="Tulis komentar..." class="block w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm focus:border-primary focus:ring-primary dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200"></textarea>
                                        <button type="button" @click="submitComment" :disabled="commentSubmitting || !commentBody.trim()" class="self-end rounded-lg bg-primary px-3 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-50">
                                            {{ commentSubmitting ? '...' : 'Kirim' }}
                                        </button>
                                    </div>

                                    <p v-if="commentLoading" class="text-xs text-slate-400">Memuat komentar...</p>
                                    <div v-else class="max-h-64 space-y-3 overflow-y-auto pr-1">
                                        <div v-for="comment in comments" :key="comment.id" class="rounded-lg border border-slate-200 bg-white p-3 dark:border-slate-700 dark:bg-slate-900">
                                            <div class="mb-1 flex items-start justify-between gap-2">
                                                <div>
                                                    <p class="text-xs font-semibold text-slate-700 dark:text-slate-200">{{ comment.user_name || 'User' }}</p>
                                                    <p class="text-[10px] text-slate-400">{{ comment.created_at_label }}</p>
                                                </div>
                                                <button v-if="comment.can_delete" type="button" @click="deleteComment(comment.id)" class="text-[10px] font-medium text-red-500 hover:text-red-600">Hapus</button>
                                            </div>
                                            <p class="whitespace-pre-wrap text-sm text-slate-600 dark:text-slate-300">{{ comment.body }}</p>
                                        </div>
                                        <p v-if="!comments.length" class="text-xs text-slate-400">Belum ada komentar.</p>
                                    </div>
                                </div>
                            </div>

                            <div class="rounded-xl border border-slate-200 bg-slate-50/50 p-4 dark:border-slate-700 dark:bg-slate-800/30">
                                <div class="mb-3 flex items-center justify-between">
                                    <h4 class="text-sm font-semibold text-dark dark:text-white">Aktivitas</h4>
                                    <span class="text-xs text-slate-400">{{ activities.length }}</span>
                                </div>
                                <div class="max-h-72 space-y-3 overflow-y-auto pr-1">
                                    <div v-for="item in activities" :key="item.id" class="flex gap-2 text-xs">
                                        <span class="mt-1 h-1.5 w-1.5 shrink-0 rounded-full bg-slate-400"></span>
                                        <div>
                                            <p class="text-slate-700 dark:text-slate-200">
                                                <span class="font-semibold">{{ item.user_name || 'Sistem' }}</span>
                                                {{ activityLabel(item.action) }}
                                                <span v-if="item.meta?.to_group" class="text-slate-500">ke {{ item.meta.to_group }}</span>
                                            </p>
                                            <p class="text-[10px] text-slate-400">{{ item.created_at_label }}</p>
                                        </div>
                                    </div>
                                    <p v-if="!activities.length && !commentLoading" class="text-xs text-slate-400">Belum ada aktivitas.</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="space-y-4">
                        <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-4 dark:border-slate-700 dark:bg-slate-800/40">
                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-1">
                                <div v-if="!task.parent_id">
                                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">Kolom Status</label>
                                    <select name="task_group_id" v-model="form.task_group_id" required class="mt-1 block w-full rounded-lg border border-slate-200 bg-white py-2 px-3 text-sm focus:border-primary focus:ring-primary dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200">
                                        <option v-for="g in taskGroups" :key="g.id" :value="g.id">{{ g.name }}</option>
                                    </select>
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">Prioritas</label>
                                    <select name="priority" v-model="form.priority" required class="mt-1 block w-full rounded-lg border border-slate-200 bg-white py-2 px-3 text-sm focus:border-primary focus:ring-primary dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200">
                                        <option value="low">Low</option>
                                        <option value="medium">Medium</option>
                                        <option value="high">High</option>
                                        <option value="urgent">Urgent</option>
                                    </select>
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">Ditugaskan ke</label>
                                    <select name="assigned_to_user_id" v-model="form.assigned_to_user_id" class="mt-1 block w-full rounded-lg border border-slate-200 bg-white py-2 px-3 text-sm focus:border-primary focus:ring-primary dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200">
                                        <option value="">Belum Ditugaskan</option>
                                        <option v-for="u in users" :key="u.id" :value="u.id">{{ u.name }}</option>
                                    </select>
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">Due Date</label>
                                    <input type="date" name="due_date" v-model="form.due_date" class="mt-1 block w-full rounded-lg border border-slate-200 py-2 px-3 text-sm focus:border-primary focus:ring-primary dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200" />
                                </div>

                                <div>
                                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">Estimasi (Jam)</label>
                                    <input type="number" step="0.5" min="0" name="estimation" v-model="form.estimation" class="mt-1 block w-full rounded-lg border border-slate-200 py-2 px-3 text-sm focus:border-primary focus:ring-primary dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200" />
                                </div>

                                <div v-if="project.pricing_type === 'fixed'">
                                    <label class="block text-sm font-medium text-slate-700 dark:text-slate-300">Fixed Price (Rp)</label>
                                    <input type="number" min="0" name="fixed_price" v-model="form.fixed_price" class="mt-1 block w-full rounded-lg border border-slate-200 py-2 px-3 text-sm focus:border-primary focus:ring-primary dark:border-slate-700 dark:bg-slate-800 dark:text-slate-200" />
                                </div>

                                <div class="flex items-center gap-2 pt-1">
                                    <input type="hidden" name="billable" value="0" />
                                    <input type="checkbox" name="billable" value="1" id="edit-billable-vue" v-model="form.billable" class="rounded text-primary focus:ring-primary" />
                                    <label for="edit-billable-vue" class="text-sm font-medium text-slate-700 dark:text-slate-300">Billable</label>
                                </div>
                            </div>
                        </div>

                        <div v-if="labels.length" class="rounded-xl border border-slate-200 bg-slate-50/70 p-4 dark:border-slate-700 dark:bg-slate-800/40">
                            <label class="mb-2 block text-sm font-medium text-slate-700 dark:text-slate-300">Label / Tags</label>
                            <div class="flex flex-wrap gap-2">
                                <label v-for="lbl in labels" :key="lbl.id" class="inline-flex items-center gap-1.5 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:hover:bg-slate-800 cursor-pointer">
                                    <input type="checkbox" name="label_ids[]" :value="lbl.id" v-model="form.label_ids" class="rounded text-primary focus:ring-primary" />
                                    <span class="h-2 w-2 rounded-full" :style="{ backgroundColor: lbl.color }"></span>
                                    <span class="text-slate-700 dark:text-slate-300">{{ lbl.name }}</span>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mt-6 flex justify-end gap-2 border-t border-slate-100 pt-4 dark:border-slate-800">
                    <button type="button" @click="$emit('close')" class="rounded-lg border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-600 transition hover:bg-slate-50 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800">Batal</button>
                    <button type="submit" :disabled="dropzoneRef?.isUploading" class="rounded-lg bg-primary px-4 py-2 text-sm font-semibold text-white transition hover:bg-blue-700 disabled:cursor-not-allowed disabled:opacity-60">
                        {{ dropzoneRef?.isUploading ? 'Menunggu upload...' : 'Simpan Perubahan' }}
                    </button>
                </div>
            </form>
        </div>

        <AttachmentPreviewModal :attachment="preview" @close="preview = null" />
    </div>
</template>

<style scoped>
.task-editor :deep(.ProseMirror) {
    min-height: 220px;
    outline: none;
}
.task-editor :deep(.ProseMirror p.is-editor-empty:first-child::before) {
    color: #94a3b8;
    content: attr(data-placeholder);
    float: left;
    height: 0;
    pointer-events: none;
}
.task-editor :deep(.ProseMirror p) {
    margin: 0.5rem 0;
}
.task-editor :deep(.ProseMirror ul),
.task-editor :deep(.ProseMirror ol) {
    padding-left: 1.25rem;
    margin: 0.5rem 0;
}
.task-editor :deep(.ProseMirror ul) {
    list-style: disc;
}
.task-editor :deep(.ProseMirror ol) {
    list-style: decimal;
}
.task-editor :deep(.ProseMirror h2) {
    font-size: 1.125rem;
    font-weight: 700;
    margin: 0.75rem 0 0.5rem;
}
</style>
