// 檔案完整路徑：resources/js/app.js
import Chart from 'chart.js/auto';
import Swal from 'sweetalert2';
import './components/media-gallery';

// 保留原有啟動日誌與全域 Chart 掛載[cite: 8]
console.log('Vite JS loaded');
window.Chart = Chart;

// 掛載 SweetAlert2 到全域，方便視圖或腳本呼叫
window.Swal = Swal;

function registerSwalAlertListener() {
    // 防止 Livewire 重新初始化時重複綁定 swal:alert 事件
    if (window.__taotiqueSwalListenerRegistered) {
        return;
    }
    window.__taotiqueSwalListenerRegistered = true;

    Livewire.on('swal:alert', (payload) => {
        // Livewire 3 dispatch 帶陣列參數時，實際資料通常在 payload[0][cite: 1]
        const data = Array.isArray(payload) ? (payload[0] ?? {}) : (payload ?? {});
        const isDark = document.documentElement.getAttribute('data-theme') === 'dark';

        Swal.fire({
            icon: data.icon ?? 'info',
            title: data.title ?? '',
            text: data.text ?? '',
            confirmButtonText: data.confirmButtonText ?? '確 認',
            allowOutsideClick: data.allowOutsideClick ?? false,
            allowEscapeKey: false,
            customClass: {
                popup: isDark ? 'swal2-dark' : '',
            },
        });
    });
}

document.addEventListener('livewire:init', () => {
    registerSwalAlertListener();
});