import './bootstrap';
import './animations';
import './motion';
import { escapeHtml, safeUrl } from './utils/dom';
import { initHeicSupport } from './heic-handler';
import { initReverbRealtime } from './reverb-chat';

window.vtEscapeHtml = escapeHtml;
window.vtSafeUrl = safeUrl;

initHeicSupport();
document.addEventListener('DOMContentLoaded', () => {
    initReverbRealtime();
});
