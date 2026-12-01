export class UI {

  // =========================
  // TOAST
  // =========================
  static toast(message, type = "info", options = {}) {

    const duration = options.duration || 3000;

    const icons = {
      ok: "bi-check-circle-fill",
      error: "bi-x-circle-fill",
      warning: "bi-exclamation-triangle-fill",
      info: "bi-info-circle-fill"
    };

    const safeType = Object.hasOwn(icons, type) ? type : "info";
    const toast = document.createElement("div");
    toast.classList.add("toast-alert", `toast-${safeType}`);
    const icon = document.createElement("i");
    icon.classList.add("bi", icons[safeType]);
    const text = document.createElement("span");
    text.textContent = message == null ? "" : String(message);
    toast.append(icon, text);

    document.body.appendChild(toast);

    // animation entrée
    setTimeout(() => toast.classList.add("show"), 50);

    // disparition auto
    setTimeout(() => {
      toast.classList.remove("show");
      setTimeout(() => toast.remove(), 300);
    }, duration);
  }
  // =========================
  // CONFIRM
  // =========================
  static confirm( options = {}) {
    const type = Object.hasOwn({ ok: true, error: true, warning: true, info: true }, options.type) ? options.type : "info";
    const yesText = options.yesText || "Oui";
    const noText = options.noText || "Non";

    return new Promise(resolve => {

      const icons = {
        ok: "bi-check-circle-fill",
        error: "bi-x-circle-fill",
        warning: "bi-exclamation-triangle-fill",
        info: "bi-info-circle-fill"
      };

      const overlay = document.createElement("div");
      overlay.className = "confirm-overlay";

      const box = document.createElement("div");
      box.classList.add("confirm-box", type);
      const icon = document.createElement("i");
      icon.classList.add("bi", icons[type]);
      const message = document.createElement("div");
      message.className = "message";
      String(options.message ?? "").split(/<br\s*\/?>/i).forEach((part, index) => {
        if (index > 0) message.appendChild(document.createElement("br"));
        message.appendChild(document.createTextNode(part));
      });
      const buttonContainer = document.createElement("div");
      buttonContainer.className = "btn-container";
      const btnYes = document.createElement("button");
      btnYes.className = "btn btn-yes";
      btnYes.textContent = String(yesText);
      buttonContainer.appendChild(btnYes);
      let btnNo = null;
      if (type !== "info") {
        btnNo = document.createElement("button");
        btnNo.className = "btn btn-no";
        btnNo.textContent = String(noText);
        buttonContainer.appendChild(btnNo);
      }
      box.append(icon, message, buttonContainer);

      overlay.appendChild(box);
      document.body.appendChild(overlay);

      // Focus automatique sur Oui
      btnYes.focus();

      btnYes.addEventListener("click", () => {
        overlay.remove();
        resolve(true);
      });
      if (btnNo) {
        btnNo.addEventListener("click", () => {
          overlay.remove();
          resolve(false);
        });
      }

      // clic en dehors
      overlay.addEventListener("click", e => {
        if (e.target === overlay) {
          overlay.remove();
          resolve(false);
        }
      });

      // touche clavier
      document.addEventListener("keydown", function escListener(e) {
        if (e.key === "Escape") {
          overlay.remove();
          resolve(false);
          document.removeEventListener("keydown", escListener);
        }
        if (e.key === "Enter") {
          overlay.remove();
          resolve(true);
          document.removeEventListener("keydown", escListener);
        }
      });

    });
  }
}
