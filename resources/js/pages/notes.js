import { createApp } from 'vue';
import NotesApp from '../components/notes/NotesApp.vue';

const el = document.getElementById('notes-app');

if (el) {
    let config = {};
    try {
        config = JSON.parse(el.dataset.config || '{}');
    } catch (e) {
        console.error('Failed to parse notes config:', e);
        config = {};
    }

    createApp(NotesApp, { config }).mount(el);
}
