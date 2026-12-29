  </div><!-- /.container -->
</main>

<footer class="footer-fb py-4 mt-auto">
  <div class="container">
    <div class="row align-items-center gy-2">
      <div class="col-md-6">
        <strong class="text-dark">FoodBridge</strong> — Connecting surplus food with communities.
        <div class="small text-muted-fb mt-1">
          Supporting UN SDG 2 (Zero Hunger) &amp; SDG 12 (Responsible Consumption and Production).
        </div>
      </div>
      <div class="col-md-6 text-md-end small text-muted-fb">
        BCI2323 Web Development Project &copy; <?= date('Y') ?>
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
