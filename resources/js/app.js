import './bootstrap';
import './animations';
import './motion';
import { initHeicSupport } from './heic-handler';
import { initReverbRealtime } from './reverb-chat';

initHeicSupport();
document.addEventListener('DOMContentLoaded', () => {
    initReverbRealtime();
});
