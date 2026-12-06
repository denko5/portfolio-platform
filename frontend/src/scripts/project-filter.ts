// Client-side filtering of the project catalogue (ADR-0008). Without JavaScript every project stays visible.
const root = document.querySelector<HTMLElement>('[data-project-filter]');

if (root) {
  const cards = [...root.querySelectorAll<HTMLElement>('[data-project]')];
  const search = root.querySelector<HTMLInputElement>('[data-filter-search]');
  const category = root.querySelector<HTMLSelectElement>('[data-filter-category]');
  const tech = root.querySelector<HTMLSelectElement>('[data-filter-tech]');
  const status = root.querySelector<HTMLElement>('[data-filter-status]');
  const empty = root.querySelector<HTMLElement>('[data-filter-empty]');

  const apply = () => {
    const text = (search?.value ?? '').trim().toLowerCase();
    let shown = 0;
    for (const card of cards) {
      const matches =
        (!category?.value || card.dataset.category === category.value) &&
        (!tech?.value || (card.dataset.tech ?? '').split(' ').includes(tech.value)) &&
        (!text || (card.dataset.search ?? '').includes(text));
      card.hidden = !matches;
      if (matches) shown++;
    }
    if (status) status.textContent = `Showing ${shown} of ${cards.length} projects`;
    if (empty) empty.hidden = shown !== 0;
  };

  // Support links such as /projects/?category=dashboards
  const params = new URLSearchParams(location.search);
  if (category && params.get('category')) category.value = params.get('category') as string;
  if (tech && params.get('technology')) tech.value = params.get('technology') as string;

  [search, category, tech].forEach((control) => control?.addEventListener('input', apply));
  apply();
}
