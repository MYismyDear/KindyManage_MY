(function () {
  "use strict";

  document.addEventListener("DOMContentLoaded", function () {
    // Auto-submit language selector cleanly without inline event handlers (CSP strict)
    var langSelect = document.getElementById("kmLangSelector");
    if (langSelect && langSelect.form) {
      langSelect.addEventListener("change", function () {
        langSelect.form.submit();
      });
    }

    // Pre-fill selected pricing plan into inquiry message
    document.querySelectorAll("[data-select-plan]").forEach(function (btn) {
      btn.addEventListener("click", function () {
        var plan = btn.getAttribute("data-select-plan") || "";
        var msgInput = document.getElementById("contactMessage");
        if (msgInput && !msgInput.value.trim()) {
          msgInput.value = plan;
        }
      });
    });
  });
})();
