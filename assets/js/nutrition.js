// Nutrition is optional. A failed search never blocks the donation form.
const searchFood = document.getElementById('searchFood');
const foodName = document.getElementById('foodName');
const query = document.getElementById('usdaQuery');
const match = document.getElementById('match');
const message = document.getElementById('lookupMessage');

function showNutrition() {
  const values = JSON.parse(match.selectedOptions[0].dataset.values || '{}');
  document.querySelectorAll('[data-nutrient]').forEach(input => {
    input.value = values[input.dataset.nutrient] ?? 'N/A';
  });
}

match.addEventListener('change', showNutrition);
foodName.addEventListener('input', () => {
  if (match.value) {
    match.value = '';
    showNutrition();
    message.textContent = 'Food name changed. Select a match again if appropriate.';
  }
});

query.addEventListener('keydown', event => {
  if (event.key === 'Enter') {
    event.preventDefault();
    searchFood.click();
  }
});

searchFood.addEventListener('click', async () => {
  const term = query.value.trim() || foodName.value.trim();
  if (!term) {
    message.textContent = 'Enter a food name first.';
    return;
  }

  searchFood.disabled = true;
  message.innerHTML = '<span class="spinner-border spinner-border-sm" aria-hidden="true"></span> Searching USDA…';
  try {
    const response = await fetch(searchFood.dataset.url + '?q=' + encodeURIComponent(term));
    const data = await response.json();
    if (!response.ok || !Array.isArray(data.foods)) {
      message.textContent = (data.error || 'Search unavailable.') + ' You can save without nutrition.';
      return;
    }
    // Keep the current choice until the donor explicitly selects another one.
    for (const option of Array.from(match.options)) {
      if (option.value && option.value !== 'keep' && !option.selected) option.remove();
    }
    for (const food of data.foods) {
      const option = new Option(food.description + ' · FDC ' + food.values.usda_fdc_id, food.key);
      option.dataset.values = JSON.stringify(food.values);
      match.add(option);
    }
    message.textContent = data.foods.length
      ? 'Select the closest match below. Check the preparation method.'
      : 'No matches found. Try a different name or continue without nutrition.';
  } catch {
    message.textContent = 'USDA search unavailable. You can still save without nutrition.';
  } finally {
    searchFood.disabled = false;
  }
});
