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
const retours = {
  "envoye": ["Merci ! Un e-mail de confirmation vient de vous être envoyé. Cliquez sur le lien qu’il contient pour valider votre inscription (pensez à regarder vos spams). ☁", false],
  "ok": ["Merci ! Un e-mail de confirmation vient de vous être envoyé. ☁", false],
  "confirmee": ["C’est confirmé ! Vous serez prévenu·e en premier de l’ouverture de la prévente. 💛", false],
  "lien-expire": ["Ce lien de confirmation a expiré. Inscrivez-vous à nouveau pour en recevoir un nouveau.", true],
  "lien-invalide": ["Ce lien de confirmation n’est pas valide. Inscrivez-vous à nouveau pour en recevoir un nouveau.", true],
  "erreur": ["L'inscription n'a pas pu être enregistrée. Merci de réessayer.", true]
};
const retour = retours[params.get("inscription")];
if (retour) {
  showMessage(retour[0], retour[1]);
  if (window.history && window.history.replaceState) {
    window.history.replaceState(null, "", window.location.pathname + "#cta");
  }
}

// Heure d'affichage du formulaire (un robot remplit tout en moins de 2 secondes)
const t0 = document.getElementById("cta-t0");
if (t0) t0.value = String(Math.floor(Date.now() / 1000));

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
        showMessage(result.message || "Merci ! Un e-mail de confirmation vient de vous être envoyé. ☁");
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

// Carrousel des soins
document.querySelectorAll("[data-carousel]").forEach((carousel) => {
  const track = carousel.querySelector(".gamme-track");
  const cards = Array.from(track.children);
  const prev = carousel.querySelector(".carousel-btn--prev");
  const next = carousel.querySelector(".carousel-btn--next");
  const dotsBox = carousel.querySelector(".carousel-dots");
  if (!track || !cards.length) return;

  const names = cards.map((c) => (c.querySelector(".gamme-name") || {}).textContent || "");
  const dots = cards.map((card, i) => {
    const dot = document.createElement("button");
    dot.type = "button";
    dot.className = "carousel-dot";
    dot.setAttribute("role", "tab");
    dot.setAttribute("aria-label", names[i]);
    dot.addEventListener("click", () => goTo(i));
    dotsBox.appendChild(dot);
    return dot;
  });

  function step() {
    const gap = parseFloat(getComputedStyle(track).columnGap) || 0;
    return cards[0].getBoundingClientRect().width + gap;
  }
  function current() {
    return Math.round(track.scrollLeft / step());
  }
  function goTo(i) {
    const idx = Math.max(0, Math.min(cards.length - 1, i));
    track.scrollTo({ left: idx * step() });
  }
  function update() {
    const maxScroll = track.scrollWidth - track.clientWidth - 8;
    const lastIdx = Math.round((track.scrollWidth - track.clientWidth) / step());
    const idx = track.scrollLeft >= maxScroll ? lastIdx : Math.min(current(), lastIdx);
    dots.forEach((d, i) => {
      d.hidden = i > lastIdx; // un point par position réellement atteignable
      d.setAttribute("aria-selected", String(i === idx));
    });
    dotsBox.hidden = lastIdx === 0;
    prev.disabled = track.scrollLeft <= 8;
    next.disabled = track.scrollLeft >= maxScroll;
  }

  prev.addEventListener("click", () => goTo(current() - 1));
  next.addEventListener("click", () => goTo(current() + 1));
  track.addEventListener("scroll", () => window.requestAnimationFrame(update), { passive: true });
  track.addEventListener("keydown", (e) => {
    if (e.key === "ArrowRight") { e.preventDefault(); goTo(current() + 1); }
    if (e.key === "ArrowLeft") { e.preventDefault(); goTo(current() - 1); }
  });
  window.addEventListener("resize", update);

  // Les liens "→ Soin ..." des moments font défiler le carrousel jusqu'au bon soin
  document.querySelectorAll('a[href^="#"]').forEach((link) => {
    const i = cards.findIndex((c) => "#" + c.id === link.getAttribute("href"));
    if (i === -1) return;
    link.addEventListener("click", () => setTimeout(() => goTo(i), 350));
  });

  update();
});
