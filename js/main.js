// Année du footer
const yearEl = document.getElementById("year");
if (yearEl) yearEl.textContent = new Date().getFullYear();

// Menu mobile
const toggle = document.querySelector(".nav-toggle");
const navLinks = document.getElementById("nav-links");

function closeMenu() {
  if (!toggle || !navLinks) return;
  navLinks.classList.remove("is-open");
  toggle.setAttribute("aria-expanded", "false");
  toggle.setAttribute("aria-label", "Ouvrir le menu");
}

if (toggle && navLinks) {
  toggle.addEventListener("click", () => {
    const open = navLinks.classList.toggle("is-open");
    toggle.setAttribute("aria-expanded", String(open));
    toggle.setAttribute("aria-label", open ? "Fermer le menu" : "Ouvrir le menu");
  });
}

// Défilement doux sur les liens internes
document.querySelectorAll('a[href^="#"]').forEach(anchor => {
  anchor.addEventListener("click", function (e) {
    const id = this.getAttribute("href");
    if (id === "#") {
      e.preventDefault();
      window.scrollTo({ top: 0, behavior: "smooth" });
      closeMenu();
      return;
    }
    const target = document.querySelector(id);
    if (target) {
      e.preventDefault();
      target.scrollIntoView({ behavior: "smooth" });
      closeMenu();
    }
  });
});

// Apparition douce des sections
const sections = document.querySelectorAll(".section, .hero");
if ("IntersectionObserver" in window) {
  const observer = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
      if (entry.isIntersecting) {
        entry.target.classList.add("visible");
        observer.unobserve(entry.target);
      }
    });
  }, { threshold: 0.15 });
  sections.forEach(el => observer.observe(el));
} else {
  sections.forEach(el => el.classList.add("visible"));
}

// Formulaire d'inscription (envoi vers inscription.php)
const form = document.getElementById("cloudnest-form");
const messageEl = document.getElementById("cta-message");

function showMessage(text, isError) {
  if (!messageEl) return;
  messageEl.textContent = text;
  messageEl.classList.toggle("is-error", Boolean(isError));
}

// Retour après un envoi sans JavaScript (redirection depuis inscription.php)
const params = new URLSearchParams(window.location.search);
if (params.get("inscription") === "ok") {
  showMessage("Merci, votre inscription est bien prise en compte. 💛");
} else if (params.get("inscription") === "erreur") {
  showMessage("L'inscription n'a pas pu être enregistrée. Merci de réessayer.", true);
}

if (form) {
  form.addEventListener("submit", async (e) => {
    e.preventDefault();

    const data = new FormData(form);
    if (window.grecaptcha && !data.get("g-recaptcha-response")) {
      showMessage("Merci de cocher la case « Je ne suis pas un robot ».", true);
      return;
    }

    const button = form.querySelector('button[type="submit"]');
    if (button) button.disabled = true;
    showMessage("Envoi en cours…");

    try {
      const response = await fetch(form.action, {
        method: "POST",
        body: data,
        headers: { "Accept": "application/json" }
      });
      const result = await response.json().catch(() => ({}));
      if (response.ok && result.ok) {
        form.reset();
        showMessage("Merci, votre inscription est bien prise en compte. 💛");
      } else {
        showMessage(result.message || "L'inscription n'a pas pu être enregistrée. Merci de réessayer.", true);
      }
    } catch (err) {
      showMessage("Connexion impossible. Merci de réessayer dans un instant.", true);
    } finally {
      if (button) button.disabled = false;
      if (window.grecaptcha) window.grecaptcha.reset();
    }
  });
}
