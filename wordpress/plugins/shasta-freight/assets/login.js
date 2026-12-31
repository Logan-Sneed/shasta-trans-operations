"use strict";
(function () {
  const form = document.getElementById("login");
  if (!form) return;
  const error = document.getElementById("error");
  const submit = form.querySelector("button[type=submit]");
  for (const button of form.querySelectorAll(".demo-account")) {
    button.addEventListener("click", () => {
      form.elements.username.value = button.dataset.user;
      form.elements.password.value = button.dataset.password;
      submit.focus();
    });
  }
  form.addEventListener("submit", async (event) => {
    event.preventDefault();
    if (submit.disabled) return;
    submit.disabled = true;
    error.textContent = "";
    try {
      const response = await fetch(form.dataset.api + "/login", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        credentials: "same-origin",
        body: JSON.stringify({ portal: form.dataset.portal, username: form.elements.username.value, password: form.elements.password.value }),
      });
      if (response.ok) {
        form.reset();
        location.replace(form.dataset.target);
        return;
      }
      const data = await response.json();
      error.textContent = data.error || data.message;
      form.elements.password.value = "";
    } catch {
      error.textContent = "Sign-in is unavailable. Please try again.";
    }
    submit.disabled = false;
  });
})();
