    </main>
    <footer class="px-4 py-3 text-muted small border-top bg-white no-print d-flex flex-wrap justify-content-between gap-2">
      <span>&copy; <?= date('Y') ?> <strong><?= e(APP_NAME) ?></strong></span>
      <span><?= e(STORE_NAME) ?></span>
    </footer>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/js/app.js"></script>
<?php if (!empty($extraScripts)): ?>
  <?= $extraScripts ?>
<?php endif; ?>
</body>
</html>
