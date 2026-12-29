  </div><!-- /.container -->
</main>

<footer class="footer-fb py-4 mt-auto">
  <div class="container">
    <div class="row align-items-center gy-2">
      <div class="col-md-6">
        <strong class="text-dark">FoodBridge</strong> — Connecting surplus food with communities.
      </div>
    </div>
  </div>
</footer>

<!-- Bootstrap 5.3 JS Bundle -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<?php if (!empty($useLeaflet)): ?>
  <!-- Leaflet Map JS -->
  <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<?php endif; ?>

<!-- Shared Client-Side Form Validation -->
<script src="<?= e(base_url('assets/js/validation.js')) ?>"></script>
</body>
</html>
