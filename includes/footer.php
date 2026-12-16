</div>
<footer class="site-footer">
    &copy; <?= date('Y') ?> Future Wave Designs. All rights reserved.
</footer>
<script>
// Previews: no right-click menu, dragging or long-press saving. The real protection is
// server-side (preview.php sends a small watermarked copy; uploads/ is closed), so this
// only stops the casual "Save image as". Paid clients download the clean file instead.
document.addEventListener('contextmenu', function (e) { if (e.target.closest('.protected-preview')) e.preventDefault(); });
document.addEventListener('dragstart', function (e) { if (e.target.closest('.protected-preview')) e.preventDefault(); });
</script>
</body>
</html>
