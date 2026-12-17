<?php
$footerLogoUrl = function_exists('tvu_asset') ? tvu_asset('tvu-logo') : 'assets/tvu-logo.svg';
$isLoggedIn = !empty($_SESSION['user']);
?>
<?php if ($isLoggedIn): ?>
        </main>
        <footer class="app-footer">
            <div class="app-footer-left">
                <img src="<?= e($footerLogoUrl) ?>" width="28" height="28" alt="Logo Đại học Trà Vinh">
                <span><strong>Đại học Trà Vinh</strong> · Hệ thống Quản lý Cây xanh khuôn viên</span>
            </div>
            <div class="app-footer-right">
                <a class="footer-hotline" href="tel:<?= e(TVU_HOTLINE_TEL) ?>">☎ Hotline: <?= e(TVU_HOTLINE_DISPLAY) ?></a>
                <span>Số 126 Nguyễn Thiện Thành, Khóm 4, Phường 5, TP. Trà Vinh</span>
            </div>
        </footer>
    </div>
</div>
<script>
(() => {
    const sidebar = document.getElementById('app-sidebar');
    const toggle = document.getElementById('sidebar-toggle');
    const backdrop = document.getElementById('sidebar-backdrop');
    if (!sidebar || !toggle || !backdrop) return;
    function setOpen(open) {
        sidebar.classList.toggle('is-open', open);
        backdrop.hidden = !open;
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    }
    toggle.addEventListener('click', () => setOpen(!sidebar.classList.contains('is-open')));
    backdrop.addEventListener('click', () => setOpen(false));
})();
</script>
<?php else: ?>
    </main>
</div>
<?php endif; ?>
</body>
</html>
