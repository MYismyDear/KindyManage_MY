(function () {
  "use strict";

  document.addEventListener("DOMContentLoaded", function () {
    // 1. Render Chart.js dashboard chart if canvas exists
    var chartCanvas = document.getElementById("kmDashboardChart");
    if (chartCanvas && typeof window.Chart !== "undefined") {
      try {
        var labels = JSON.parse(chartCanvas.getAttribute("data-labels") || "[]");
        var values = JSON.parse(chartCanvas.getAttribute("data-values") || "[]");
        new window.Chart(chartCanvas, {
          type: "bar",
          data: {
            labels: labels,
            datasets: [
              {
                label: chartCanvas.getAttribute("data-series-label") || "Summary",
                data: values,
                backgroundColor: ["#1f6f78", "#2a9d8f", "#e9c46a", "#e76f51", "#264653"],
                borderRadius: 6
              }
            ]
          },
          options: {
            responsive: true,
            plugins: { legend: { display: false } },
            scales: { y: { beginAtZero: true } }
          }
        });
      } catch (err) {
        // Ignore malformed chart payload
      }
    }

    // 2. Bilingual template auto-fill in Email Composer
    var tplSelect = document.getElementById("kmTemplateSelect");
    var subjectInput = document.getElementById("kmEmailSubject");
    var bodyTextarea = document.getElementById("kmEmailBody");
    var langSelect = document.getElementById("kmEmailLang");

    if (tplSelect && subjectInput && bodyTextarea) {
      tplSelect.addEventListener("change", function () {
        var opt = tplSelect.options[tplSelect.selectedIndex];
        if (!opt || !opt.value) return;
        subjectInput.value = opt.getAttribute("data-subject") || "";
        bodyTextarea.value = opt.getAttribute("data-body") || "";
        if (langSelect && opt.getAttribute("data-lang")) {
          langSelect.value = opt.getAttribute("data-lang");
        }
      });
    }

    // 3. Email Preview rendering using safe DOM text/preview container
    var previewBtn = document.getElementById("kmPreviewEmailBtn");
    var previewBox = document.getElementById("kmEmailPreviewBox");
    var previewSubj = document.getElementById("kmPreviewSubject");
    var previewBody = document.getElementById("kmPreviewBody");

    if (previewBtn && previewBox && previewSubj && previewBody && subjectInput && bodyTextarea) {
      previewBtn.addEventListener("click", function () {
        previewSubj.textContent = subjectInput.value || "(No Subject)";
        // Render safe plain-text preview to prevent client-side XSS during preview
        var tmp = document.createElement("div");
        tmp.textContent = bodyTextarea.value.replace(/<[^>]+>/g, " ");
        previewBody.textContent = tmp.textContent;
        previewBox.classList.remove("d-none");
      });
    }

    // 4. AI Email Assistant Draft Request (requires teacher review & explicit confirm)
    var aiBtn = document.getElementById("kmGenerateAiDraftBtn");
    var aiPrompt = document.getElementById("kmAiInstruction");
    var aiStatus = document.getElementById("kmAiStatus");
    var csrfMeta = document.querySelector('meta[name="csrf-token"]');

    if (aiBtn && aiPrompt && subjectInput && bodyTextarea) {
      aiBtn.addEventListener("click", function () {
        var instruction = aiPrompt.value.trim();
        if (!instruction) return;

        aiBtn.disabled = true;
        if (aiStatus) aiStatus.textContent = "Generating draft...";

        fetch("/api/v1/emails/ai-draft", {
          method: "POST",
          headers: {
            "Content-Type": "application/json",
            "Accept": "application/json",
            "X-CSRF-Token": csrfMeta ? csrfMeta.getAttribute("content") : ""
          },
          body: JSON.stringify({
            instruction: instruction,
            language: langSelect ? langSelect.value : "en"
          })
        })
          .then(function (r) { return r.json(); })
          .then(function (data) {
            if (data && data.subject) {
              subjectInput.value = data.subject;
              bodyTextarea.value = data.body_html || "";
              if (aiStatus) aiStatus.textContent = "Draft ready — please review carefully and tick confirmation before sending.";
            }
          })
          .catch(function () {
            if (aiStatus) aiStatus.textContent = "Failed to generate draft.";
          })
          .finally(function () {
            aiBtn.disabled = false;
          });
      });
    }

    // 5. Confirmation prompts for sensitive form submits
    document.querySelectorAll("form[data-confirm]").forEach(function (form) {
      form.addEventListener("submit", function (ev) {
        var msg = form.getAttribute("data-confirm");
        if (msg && !window.confirm(msg)) {
          ev.preventDefault();
        }
      });
    });
  });
})();
