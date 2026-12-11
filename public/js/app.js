/* CPNS SMART - Shared Frontend Scripts */
document.addEventListener('DOMContentLoaded', () => {
    // Mobile sidebar toggle
    const toggleBtn = document.getElementById('sidebarToggleBtn');
    const sidebar = document.getElementById('appSidebar');
    const backdrop = document.getElementById('sidebarBackdrop');

    if (toggleBtn && sidebar && backdrop) {
        const toggleSidebar = () => {
            sidebar.classList.toggle('show');
            backdrop.classList.toggle('show');
        };
        toggleBtn.addEventListener('click', toggleSidebar);
        backdrop.addEventListener('click', toggleSidebar);
    }

    // SweetAlert2 Logout Confirmation
    document.querySelectorAll('.btn-logout-confirm').forEach(btn => {
        btn.addEventListener('click', function (e) {
            e.preventDefault();
            const href = this.getAttribute('href');
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    title: 'Keluar dari Aplikasi?',
                    text: 'Pastikan seluruh pekerjaan atau sesi ujian Anda telah disimpan.',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonColor: '#DC2626',
                    cancelButtonColor: '#64748B',
                    confirmButtonText: 'Ya, Logout',
                    cancelButtonText: 'Batal'
                }).then((result) => {
                    if (result.isConfirmed) {
                        window.location.href = href;
                    }
                });
            } else if (confirm('Apakah Anda yakin ingin logout?')) {
                window.location.href = href;
            }
        });
    });

    // SweetAlert2 Delete Confirmation Forms
    document.querySelectorAll('.form-confirm-delete').forEach(form => {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            const msg = this.dataset.confirmMessage || 'Data yang dihapus tidak dapat dikembalikan.';
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    title: 'Konfirmasi Hapus',
                    text: msg,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#DC2626',
                    cancelButtonColor: '#64748B',
                    confirmButtonText: 'Ya, Hapus',
                    cancelButtonText: 'Batal'
                }).then((res) => {
                    if (res.isConfirmed) {
                        form.submit();
                    }
                });
            } else if (confirm(msg)) {
                form.submit();
            }
        });
    });
});
