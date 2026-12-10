/**
 * ShreeRamSoft Inventory ERP
 * Core Client-side Scripts
 */

document.addEventListener('DOMContentLoaded', function () {
    // 1. Sidebar Toggle & Persistence
    const sidebar = document.getElementById('erp-sidebar');
    const toggleBtn = document.getElementById('sidebar-toggle-btn');

    if (sidebar && toggleBtn) {
        // Restore state
        if (localStorage.getItem('erp_sidebar_collapsed') === 'true') {
            sidebar.classList.add('collapsed');
        }

        toggleBtn.addEventListener('click', function () {
            sidebar.classList.toggle('collapsed');
            localStorage.setItem('erp_sidebar_collapsed', sidebar.classList.contains('collapsed'));
        });
    }

    // 2. Live IST Clock
    const clockElem = document.getElementById('live-clock');
    if (clockElem) {
        function updateClock() {
            const now = new Date();
            // Format for Indian Timezone
            const options = {
                timeZone: 'Asia/Kolkata',
                day: '2-digit',
                month: 'short',
                year: 'numeric',
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit',
                hour12: true
            };
            clockElem.textContent = now.toLocaleString('en-IN', options);
        }
        updateClock();
        setInterval(updateClock, 1000);
    }

    // 3. Quick Table Search Filter
    const searchInputs = document.querySelectorAll('[data-table-search]');
    searchInputs.forEach(input => {
        const targetSelector = input.getAttribute('data-table-search');
        const targetTable = document.querySelector(targetSelector);
        if (!targetTable) return;

        input.addEventListener('keyup', function () {
            const query = this.value.toLowerCase().trim();
            const rows = targetTable.querySelectorAll('tbody tr');
            rows.forEach(row => {
                const text = row.textContent.toLowerCase();
                row.style.display = text.includes(query) ? '' : 'none';
            });
        });
    });

    // 4. Duplicate Form Submission Prevention
    const forms = document.querySelectorAll('form:not(.no-double-submit)');
    forms.forEach(form => {
        form.addEventListener('submit', function (e) {
            if (this.dataset.submitted === 'true') {
                e.preventDefault();
                return false;
            }
            this.dataset.submitted = 'true';
            const submitBtn = this.querySelector('button[type="submit"]');
            if (submitBtn) {
                submitBtn.disabled = true;
                const originalHtml = submitBtn.innerHTML;
                submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Processing...';
            }
        });
    });

    // 5. Auto dismiss flash alerts after 6 seconds
    setTimeout(() => {
        const alerts = document.querySelectorAll('.flash-messages-container .alert');
        alerts.forEach(alert => {
            const bsAlert = bootstrap.Alert.getOrCreateInstance(alert);
            if (bsAlert) bsAlert.close();
        });
    }, 6000);
});

/**
 * Confirm delete helper
 */
function confirmAction(message, redirectUrl) {
    if (confirm(message || 'Are you sure you want to proceed with this action?')) {
        window.location.href = redirectUrl;
    }
}
