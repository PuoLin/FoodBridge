// Shared client-side form validation using Bootstrap feedback
// Add class="needs-validation" and novalidate to forms that need validation.

document.addEventListener('DOMContentLoaded', function () {
  const forms = document.querySelectorAll('.needs-validation');

  forms.forEach(function (form) {
    form.addEventListener('submit', function (event) {
      // Check optional time range (e.g., Event end_time must be after start_time)
      const startInput = form.querySelector('[name="start_time"]');
      const endInput = form.querySelector('[name="end_time"]');
      if (startInput && endInput && startInput.value && endInput.value) {
        if (endInput.value <= startInput.value) {
          endInput.setCustomValidity('End time must be later than start time.');
        } else {
          endInput.setCustomValidity('');
        }
      }

      // Check optional confirm password match (Register form)
      const passInput = form.querySelector('[name="password"]');
      const confirmInput = form.querySelector('[name="confirm_password"]');
      if (passInput && confirmInput && confirmInput.value) {
        if (confirmInput.value !== passInput.value) {
          confirmInput.setCustomValidity('Passwords do not match.');
        } else {
          confirmInput.setCustomValidity('');
        }
      }

      if (!form.checkValidity()) {
        event.preventDefault();
        event.stopPropagation();
      }

      form.classList.add('was-validated');
    });
  });
});
