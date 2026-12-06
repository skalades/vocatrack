@props([
    'unreadAnnouncements' => [],
    'readUrlTemplate' => '',
    'systemLogo' => null,
])

<x-student.announcement-modal :system-logo="$systemLogo" />

@once
@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const rawUnread = @json($unreadAnnouncements ?? []);
        const userId = {{ Auth::id() ?? 0 }};
        const storageKey = 'vt_read_announcements_' + userId;
        const readUrlTemplate = @json($readUrlTemplate);

        if (!rawUnread || rawUnread.length === 0) {
            return;
        }

        let storedReadIds = [];
        try {
            storedReadIds = JSON.parse(localStorage.getItem(storageKey) || '[]');
        } catch (e) {
            storedReadIds = [];
        }

        const activeQueue = rawUnread.filter(item => !storedReadIds.includes(item.id));
        if (activeQueue.length === 0) {
            return;
        }

        let currentIndex = 0;

        const catStyles = {
            penting:  { text: 'text-[#BA1A1A]', bg: 'bg-[#FFEDEA]', dot: 'bg-[#BA1A1A]' },
            kegiatan: { text: 'text-[#0F7A66]', bg: 'bg-[#DDF3EC]', dot: 'bg-[#0F7A66]' },
            akademik: { text: 'text-[#555F71]', bg: 'bg-[#EEF3F1]', dot: 'bg-[#555F71]' },
            libur:    { text: 'text-[#7A4B00]', bg: 'bg-[#FFF1D6]', dot: 'bg-[#7A4B00]' },
            dudi:     { text: 'text-[#2D4DB3]', bg: 'bg-[#E3EAFF]', dot: 'bg-[#2D4DB3]' },
            umum:     { text: 'text-[#36504A]', bg: 'bg-[#EEF3F1]', dot: 'bg-[#36504A]' }
        };

        function renderQueueModal(item, idx, total) {
            const modal = document.getElementById('announcement-modal');
            const titleEl = document.getElementById('modal-title');
            const contentEl = document.getElementById('modal-content');
            const authorEl = document.getElementById('modal-author');
            const targetEl = document.getElementById('modal-target');
            const dateEl = document.getElementById('modal-date');
            const majorBadge = document.getElementById('modal-major-badge');
            const catBadge = document.getElementById('modal-category-badge');
            const queueIndicator = document.getElementById('modal-queue-indicator');
            const imgContainer = document.getElementById('modal-image-container');
            const img = document.getElementById('modal-image');

            if (!modal) return;

            if (titleEl) titleEl.textContent = item.title || '';
            if (contentEl) contentEl.textContent = item.content || '';
            if (authorEl) authorEl.textContent = item.author_name || 'Pihak Sekolah';
            if (targetEl) targetEl.textContent = item.target_scope || '';
            if (dateEl) dateEl.textContent = item.published_at || '';

            if (majorBadge) {
                if (item.major_name) {
                    majorBadge.textContent = item.major_name;
                    majorBadge.classList.remove('hidden');
                } else {
                    majorBadge.classList.add('hidden');
                }
            }

            if (catBadge) {
                const style = catStyles[item.category] || catStyles.umum;
                catBadge.className = `inline-flex items-center gap-1.5 h-6 px-2.5 rounded-full text-[11px] font-bold ${style.bg} ${style.text}`;
                catBadge.innerHTML = `<span class="w-1.5 h-1.5 rounded-full ${style.dot}"></span><span>${item.category_label || 'Umum'}</span>`;
            }

            if (window.renderStudentAnnouncementImages) {
                window.renderStudentAnnouncementImages(item.image_urls, item.image_url, item.title);
            } else if (imgContainer && img) {
                if (item.image_url) {
                    img.src = item.image_url;
                    imgContainer.classList.remove('hidden');
                } else {
                    imgContainer.classList.add('hidden');
                    img.removeAttribute('src');
                }
            }

            if (queueIndicator) {
                if (total > 1) {
                    queueIndicator.textContent = `${idx + 1} dari ${total}`;
                    queueIndicator.classList.remove('hidden');
                } else {
                    queueIndicator.classList.add('hidden');
                }
            }

            modal.classList.remove('hidden');
            document.body.style.overflow = 'hidden';
        }

        window.handleAnnouncementModalClose = function() {
            if (currentIndex < activeQueue.length) {
                const currentItem = activeQueue[currentIndex];

                try {
                    const currentRead = JSON.parse(localStorage.getItem(storageKey) || '[]');
                    if (!currentRead.includes(currentItem.id)) {
                        currentRead.push(currentItem.id);
                        localStorage.setItem(storageKey, JSON.stringify(currentRead));
                    }
                } catch (e) {}

                if (readUrlTemplate) {
                    const url = readUrlTemplate.replace('__ID__', String(currentItem.id));
                    fetch(url, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                            'Accept': 'application/json'
                        }
                    }).catch(err => console.warn('Failed to mark announcement read:', err));
                }

                currentIndex++;
            }

            if (currentIndex < activeQueue.length) {
                renderQueueModal(activeQueue[currentIndex], currentIndex, activeQueue.length);
            } else {
                const modal = document.getElementById('announcement-modal');
                if (modal) modal.classList.add('hidden');
                document.body.style.overflow = '';
            }
        };

        renderQueueModal(activeQueue[0], 0, activeQueue.length);
    });
</script>
@endpush
@endonce
