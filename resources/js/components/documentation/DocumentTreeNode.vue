<script setup>
import { computed, ref, watch } from 'vue';
import { statusDotClass } from './utils';

const props = defineProps({
    node: {
        type: Object,
        required: true,
    },
    activeId: {
        type: Number,
        default: null,
    },
    depth: {
        type: Number,
        default: 0,
    },
    baseUrl: {
        type: String,
        required: true,
    },
});

defineEmits(['create-child', 'delete']);

function containsActive(node, activeId) {
    if (!activeId || !node?.children) {
        return false;
    }

    return node.children.some(
        (child) => Number(child.id) === Number(activeId) || containsActive(child, activeId)
    );
}

function getCollapsedNodes() {
    try {
        return JSON.parse(localStorage.getItem('doc_collapsed_nodes') || '[]');
    } catch {
        return [];
    }
}

function setNodeCollapsed(nodeId, collapsed) {
    try {
        const list = new Set(getCollapsedNodes());
        if (collapsed) {
            list.add(Number(nodeId));
        } else {
            list.delete(Number(nodeId));
        }
        localStorage.setItem('doc_collapsed_nodes', JSON.stringify([...list]));
    } catch {}
}

const hasChildren = computed(() => Boolean(props.node.children && props.node.children.length));
const isActive = computed(() => Number(props.activeId) === Number(props.node.id));
const hasActiveChild = computed(() => containsActive(props.node, props.activeId));

const isOpen = ref(!getCollapsedNodes().includes(Number(props.node.id)));

watch(
    hasActiveChild,
    (val) => {
        if (val) {
            isOpen.value = true;
        }
    },
    { immediate: true }
);

watch(isOpen, (val) => {
    setNodeCollapsed(props.node.id, !val);
});

const href = computed(() => `${props.baseUrl}?page=${props.node.id}`);
</script>

<template>
    <li>
        <div class="group flex items-center gap-1 rounded-md py-1.5 pr-1 text-sm"
            :class="isActive
                ? 'bg-primary/10 font-semibold text-primary'
                : 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800'"
            :style="{ paddingLeft: `${depth * 14 + 6}px` }">
            <button v-if="hasChildren" type="button"
                class="flex h-5 w-5 shrink-0 items-center justify-center rounded text-slate-400 hover:bg-slate-200 hover:text-slate-700 dark:hover:bg-slate-700 dark:hover:text-slate-200"
                :title="isOpen ? 'Ciutkan subhalaman' : 'Bentangkan subhalaman'"
                @click.stop="isOpen = !isOpen">
                <svg class="h-3.5 w-3.5 transform transition-transform duration-150"
                    :class="{ 'rotate-90': isOpen }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7" />
                </svg>
            </button>
            <span v-else class="w-5 shrink-0"></span>

            <a :href="href" class="min-w-0 flex-1 truncate" :title="node.title">{{ node.title }}</a>

            <span class="h-1.5 w-1.5 shrink-0 rounded-full" :class="statusDotClass(node.status?.value)"></span>

            <button type="button" title="Tambah subhalaman"
                class="hidden shrink-0 rounded px-1 text-slate-400 hover:text-primary group-hover:block"
                @click="$emit('create-child', node.id)">+</button>
            <button type="button" title="Hapus halaman"
                class="hidden shrink-0 rounded px-1 text-slate-400 hover:text-red-500 group-hover:block"
                @click="$emit('delete', node.id)">&times;</button>
        </div>

        <ul v-if="hasChildren" v-show="isOpen" class="space-y-1">
            <DocumentTreeNode v-for="child in node.children" :key="child.id" :node="child" :active-id="activeId"
                :depth="depth + 1" :base-url="baseUrl" @create-child="$emit('create-child', $event)"
                @delete="$emit('delete', $event)" />
        </ul>
    </li>
</template>
