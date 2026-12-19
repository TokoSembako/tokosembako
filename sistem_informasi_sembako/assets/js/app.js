// Helper JS umum untuk Sistem Informasi Penjualan Sembako
document.addEventListener('DOMContentLoaded', () => {
  // Toggle sidebar mobile
  const btnToggle = document.getElementById('btnSidebarToggle');
  const sidebar = document.getElementById('appSidebar');
  const backdrop = document.getElementById('sidebarBackdrop');

  const closeSidebar = () => {
    sidebar?.classList.remove('show');
    backdrop?.classList.remove('show');
  };

  btnToggle?.addEventListener('click', () => {
    sidebar?.classList.toggle('show');
    backdrop?.classList.toggle('show');
  });

  backdrop?.addEventListener('click', closeSidebar);

  // Auto-dismiss flash alert setelah 6 detik
  const flashAlert = document.querySelector('.alert-auto-dismiss');
  if (flashAlert) {
    setTimeout(() => {
      const bsAlert = bootstrap.Alert.getOrCreateInstance(flashAlert);
      bsAlert.close();
    }, 6000);
  }
});

function formatRupiah(angka) {
  const num = Math.round(Number(angka) || 0);
  const sign = num < 0 ? '-Rp ' : 'Rp ';
  return sign + Math.abs(num).toLocaleString('id-ID');
}
