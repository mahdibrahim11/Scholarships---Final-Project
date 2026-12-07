</main>
<footer class="site-footer">
  <div class="container d-flex flex-column flex-md-row justify-content-between gap-2">
    <span><?= e(config('app.name')) ?>: ICS 325 final project, Fall 2026. Version <?= e(APP_VERSION) ?>.</span>
    <span>Always confirm details on the scholarship provider's official page before applying.</span>
  </div>
</footer>
<script src="https://code.jquery.com/jquery-3.7.1.min.js" integrity="sha256-/JqT3SQfawRcv/BIHPThkBvs0OEvtFFmqPF/lYI/Cxo=" crossorigin="anonymous"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" integrity="sha384-YvpcrYf0tY3lHB60NNkmXc5s9fDVZLESaAA55NDzOxhy9GkcIdslK1eN7N6jIeHz" crossorigin="anonymous"></script>
<?php
// $extraScripts is written by our own pages (never from visitor input). Give each INLINE script the page's nonce so the
// Content-Security-Policy lets it run; scripts with a src="..." are allowed by host instead.
echo preg_replace('/<script(?![^>]*\bsrc=)(?![^>]*\bnonce=)/i', '<script nonce="' . e(csp_nonce()) . '"', (string)($extraScripts ?? ''));
?>
</body>
</html>
