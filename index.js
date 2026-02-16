document.addEventListener("DOMContentLoaded", () => {
  const tabs = Array.from(document.querySelectorAll(".tab-btn"));
  const panels = Array.from(document.querySelectorAll(".auth-form"));

  tabs.forEach((tab) => {
    tab.addEventListener("click", () => {
      const selected = tab.dataset.tab;
      tabs.forEach((btn) => btn.classList.toggle("active", btn === tab));
      panels.forEach((panel) => {
        panel.classList.toggle("hidden", panel.dataset.panel !== selected);
      });
    });
  });

  const searchInput = document.getElementById("searchInput");
  const categoryFilter = document.getElementById("categoryFilter");
  const cards = Array.from(document.querySelectorAll("#productGrid .card"));

  const applyFilters = () => {
    const term = (searchInput?.value || "").trim().toLowerCase();
    const category = categoryFilter?.value || "all";

    cards.forEach((card) => {
      const name = (card.dataset.name || "").toLowerCase();
      const cardCategory = card.dataset.category || "";
      const matchTerm = !term || name.includes(term);
      const matchCategory = category === "all" || category === cardCategory;
      card.style.display = matchTerm && matchCategory ? "block" : "none";
    });
  };

  searchInput?.addEventListener("input", applyFilters);
  categoryFilter?.addEventListener("change", applyFilters);

  const yearEl = document.getElementById("year");
  if (yearEl) {
    yearEl.textContent = String(new Date().getFullYear());
  }
});
